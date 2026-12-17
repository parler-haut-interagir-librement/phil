<?php

declare(strict_types=1);

namespace Phil\ReceiptEmail\Application;

use Dom\Element;
use Dom\HTMLDocument;
use Phil\ReceiptEmail\Domain\Exception\InvalidReceipt;
use Phil\ReceiptEmail\Domain\Exception\NotTransactional;

/**
 * Checks a rendered receipt before it is sent, whoever wrote its template: a receipt is a transactional message.
 *
 * - **A plain-text part**, never blank, beside the HTML.
 * - **No remote content**: every image is embedded and shown as `cid:` — no pixel, no address the client loads and
 *   the sender could count —; no script, frame, object, embed, linked style sheet nor `srcset`; an element of an
 *   inline SVG refers by `href` or `xlink:href` to a fragment of the receipt or to `cid:` only, its links aside; and
 *   styles read as a browser reads them by {@see StyleCheck}: no `url()` that is not `cid:`, no `@import`, no function
 *   that loads.
 * - **No tracked link**: no link carries a campaign or click-tracking parameter (`utm_*`, `gclid`, `fbclid`,
 *   `mc_eid`, `_hsenc`…).
 *
 * The HTML is read by PHP's HTML5 parser, at most 2 MiB of it.
 */
final readonly class TransactionalCheck
{
    /** The largest HTML part checked, in bytes. */
    public const int MAX_HTML_BYTES = 2_097_152;

    /** The elements that load something other than an embedded image. */
    private const string REMOTE_ELEMENTS = 'script, iframe, frame, object, embed, link, audio, video, source, track, picture, input[type=image], meta[http-equiv=refresh i], [srcset]';

    private const string SVG = 'http://www.w3.org/2000/svg';

    private StyleCheck $styles;

    /** The query parameters that tag a link for tracking. */
    private const string TRACKING_PARAMETER = '/^(?:utm_[a-z0-9_]*|gclid|gbraid|wbraid|dclid|fbclid|msclkid|twclid|ttclid|li_fat_id|mc_cid|mc_eid|_hsenc|_hsmi|__hssc|__hstc|__hsfp|hsctatracking|mkt_tok|vero_id|vero_conv|oly_anon_id|oly_enc_id|_kx|ml_subscriber|ml_subscriber_hash|ck_subscriber_id|trk|trkid|ref_id|s_cid|icid|wickedid|yclid|_openstat|igshid|srsltid)$/i';

    /**
     * @param list<string> $extraCssFunctions the CSS functions a style may call besides those that load nothing by
     *                                        default — a function the application knows to load nothing either —,
     *                                        never one that loads, such as `url()` or `image-set()`
     *
     * @throws InvalidReceipt when a name is no CSS name, or names a function that loads
     */
    public function __construct(array $extraCssFunctions = [])
    {
        $this->styles = new StyleCheck($extraCssFunctions);
    }

    /**
     * @return RenderedReceipt the receipt checked
     *
     * @throws NotTransactional when the receipt is not transactional
     */
    public function check(RenderedReceipt $receipt): RenderedReceipt
    {
        if ('' === trim($receipt->text)) {
            throw NotTransactional::because('A receipt has a plain-text part beside its HTML.');
        }

        if (\strlen($receipt->html) > self::MAX_HTML_BYTES) {
            throw NotTransactional::because(\sprintf('A receipt has at most %d KiB of HTML.', intdiv(self::MAX_HTML_BYTES, 1024)));
        }

        $document = HTMLDocument::createFromString($receipt->html, \LIBXML_NOERROR);

        if ($document->querySelector(self::REMOTE_ELEMENTS) instanceof Element) {
            throw NotTransactional::because('A receipt loads nothing: no script, frame, object, media, linked style sheet, srcset or refresh.');
        }

        foreach ($document->querySelectorAll('img') as $image) {
            $this->embedded($image->getAttribute('src') ?? '', 'An image');
        }

        foreach ($document->querySelectorAll('[background]') as $element) {
            $this->embedded($element->getAttribute('background') ?? '', 'A background');
        }

        foreach ($document->querySelectorAll('[style]') as $element) {
            $this->styles->check($element->getAttribute('style') ?? '');
        }

        foreach ($document->querySelectorAll('style') as $style) {
            $this->styles->check($style->textContent ?? '');
        }

        foreach ($document->querySelectorAll('[href]') as $link) {
            $this->untracked($link->getAttribute('href') ?? '');
        }

        foreach ($document->querySelectorAll('svg, svg *') as $element) {
            if (self::SVG === $element->namespaceURI) {
                $this->svgReference($element);
            }
        }

        return $receipt;
    }

    /**
     * An element of an inline SVG — `<image>`, `<use>`, `<feImage>`, a gradient or a pattern — loads what its `href` or
     * `xlink:href` names; a link, `<a>`, is followed only when clicked.
     */
    private function svgReference(Element $element): void
    {
        // The plain href of a link is checked with every other link.
        if ('a' === $element->localName) {
            $this->untracked($element->getAttribute('xlink:href') ?? '');

            return;
        }

        foreach (['href', 'xlink:href'] as $attribute) {
            $reference = strtolower(trim($element->getAttribute($attribute) ?? '#', " \t\n\r\f"));

            if (!str_starts_with($reference, '#') && !str_starts_with($reference, 'cid:')) {
                throw NotTransactional::because('An element of an SVG of a receipt refers to a part of the receipt or to "cid:" only, never to an address.');
            }
        }
    }

    private function embedded(string $source, string $what): void
    {
        if (!str_starts_with(strtolower(trim($source)), 'cid:')) {
            throw NotTransactional::because(\sprintf('%s of a receipt is embedded and shown as "cid:", never loaded from an address: no tracking pixel.', $what));
        }
    }

    private function untracked(string $link): void
    {
        // The fragment is read by the browser only: what follows "#" is never sent, "?" included.
        $href = explode('#', $link, 2)[0];
        $start = strpos($href, '?');

        if (false === $start) {
            return;
        }

        $query = substr($href, $start + 1);

        foreach (explode('&', str_replace(';', '&', $query)) as $pair) {
            $name = rawurldecode(str_replace('+', ' ', explode('=', $pair, 2)[0]));

            if (1 === preg_match(self::TRACKING_PARAMETER, trim($name))) {
                throw NotTransactional::because('A link of a receipt carries no tracking parameter.');
            }
        }
    }
}
