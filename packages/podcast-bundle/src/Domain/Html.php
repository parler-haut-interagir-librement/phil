<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain;

use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * The HTML an author may write: text, headings, lists, tables, links and images. Its addresses are absolute. No script,
 * style, class nor identifier is left, so that it goes as it is into a page or a feed.
 *
 * @internal
 */
final class Html
{
    /** The elements kept, with their attributes besides `lang` and `dir`. */
    private const array KEPT = [
        'a' => ['href', 'title', 'hreflang'],
        'abbr' => ['title'],
        'b' => [], 'blockquote' => [], 'br' => [], 'caption' => [], 'cite' => [], 'code' => [], 'dd' => [], 'del' => [], 'dl' => [], 'dt' => [], 'em' => [],
        'figcaption' => [], 'figure' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [], 'hr' => [], 'i' => [],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
        'ins' => [], 'li' => [], 'ol' => ['start', 'reversed'], 'p' => [], 'pre' => [], 'q' => [], 's' => [], 'small' => [], 'strong' => [], 'sub' => [], 'sup' => [], 'table' => [], 'tbody' => [],
        'td' => ['colspan', 'rowspan'],
        'tfoot' => [],
        'th' => ['colspan', 'rowspan', 'scope'],
        'thead' => [], 'tr' => [], 'u' => [], 'ul' => [],
    ];

    /** The elements removed with their text kept; any other is removed with what it holds. */
    private const array UNWRAPPED = ['address', 'article', 'aside', 'center', 'details', 'div', 'font', 'footer', 'h1', 'header', 'label', 'main', 'mark', 'nav', 'section', 'span', 'summary', 'time'];

    /**
     * The HTML made safe; null when it shows nothing. What it gives, given back, does not change.
     *
     * @throws InputRefused when it is not UTF-8, or is longer than the bound before or after
     */
    public static function optional(?string $html, int $max): ?string
    {
        $text = Text::optionalText($html, $max);

        if (null === $text) {
            return null;
        }

        // Again on what comes out: a character reference may have written a control character or a direction mark.
        $safe = Text::optionalText(self::sanitizer()->sanitize($text), $max);

        return null !== $safe && (1 === preg_match('/[^\s\p{Z}]/u', strip_tags($safe)) || 1 === preg_match('/<img [^>]*src="/', $safe)) ? $safe : null;
    }

    private static function sanitizer(): HtmlSanitizer
    {
        // The length is checked before: past its own bound, the sanitizer cuts the text without a word.
        $config = new HtmlSanitizerConfig()
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowMediaSchemes(['https', 'http'])
            ->withMaxInputLength(-1);

        foreach (self::KEPT as $element => $attributes) {
            $config = $config->allowElement($element, [...$attributes, 'lang', 'dir']);
        }

        foreach (self::UNWRAPPED as $element) {
            $config = $config->blockElement($element);
        }

        return new HtmlSanitizer($config);
    }
}
