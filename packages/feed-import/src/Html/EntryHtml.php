<?php

declare(strict_types=1);

namespace Phil\FeedImport\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Phil\FeedImport\Feed\Links;
use Phil\Markup\HtmlPurifier;
use Phil\Markup\Level;

/**
 * The HTML of an entry made safe to show on the application's pages, keeping where its links and images lead.
 *
 * The fragment is parsed as a browser parses it, by PHP's HTML5 parser; every `href` and `src` is made absolute
 * against the base of the entry — a relative address would otherwise lead into the application's own site —, and one
 * that cannot be resolved is removed; `srcset` is removed. The images follow the `ImagePolicy`. The result then passes
 * through the purifier of `phil/markup` at its level — `forum` by default: paragraphs, links, lists, quotes, code and
 * images, nothing that runs or submits —, which has the last word. An HTML that comes out empty is null.
 */
final readonly class EntryHtml
{
    public function __construct(
        private HtmlPurifier $purifier,
        private Level $level = Level::Forum,
        private ImagePolicy $images = ImagePolicy::Link,
    ) {
    }

    /**
     * @param ?string $base the address relative addresses resolve against
     */
    public function clean(?string $html, ?string $base): ?string
    {
        if (null === $html) {
            return null;
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body></body></html>', \LIBXML_NOERROR);
        $body = $document->body;
        \assert($body instanceof Element);
        $body->innerHTML = $html;

        foreach ($body->querySelectorAll('[href], [src], [srcset]') as $element) {
            $element->removeAttribute('srcset');

            foreach (['href', 'src'] as $attribute) {
                $value = $element->getAttribute($attribute);
                $resolved = null === $value ? null : Links::resolve($value, $base);

                if (null !== $resolved) {
                    $element->setAttribute($attribute, $resolved);
                } else {
                    $element->removeAttribute($attribute);
                }
            }
        }

        foreach ($body->querySelectorAll('img') as $image) {
            $this->image($document, $image);
        }

        $clean = trim($this->purifier->purify($body->innerHTML, $this->level));

        return '' === $clean ? null : $clean;
    }

    private function image(HTMLDocument $document, Element $image): void
    {
        if (ImagePolicy::Keep === $this->images) {
            return;
        }

        $alt = trim((string) $image->getAttribute('alt'));
        $src = $image->getAttribute('src');

        if (ImagePolicy::Link === $this->images && null !== $src && !$image->closest('a') instanceof Element) {
            $link = $document->createElement('a');
            $link->setAttribute('href', $src);
            $link->textContent = '' === $alt ? $src : $alt;
            $image->replaceWith($link);
        } else {
            $image->replaceWith($alt);
        }
    }
}
