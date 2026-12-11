<?php

declare(strict_types=1);

namespace Phil\DocumentPreview;

use Phil\DocumentPreview\Exception\InvalidDocument;

/**
 * The words of a preview, in the language of the page: the link's text, the message of a browser that shows no PDF,
 * the name of a page image, the button that opens the scripted viewer, and how a size is written.
 */
final readonly class PreviewLabels
{
    private const string NO_BREAK = "\u{00A0}";

    /**
     * @param string       $link        the text of the link to the document, with `{title}` and `{details}`
     *                                  (its format, then its size when known)
     * @param string       $unavailable what a browser that cannot show a PDF in the page shows in its place
     * @param list<string> $units       the units of a size, in powers of 1000: bytes, kilo, mega, giga
     * @param string       $pageImage   the text alternative of a page image, and of a page the scripted viewer draws,
     *                                  with `{page}` and `{title}`
     * @param string       $openViewer  the button that draws the document in the page where the browser cannot
     *
     * @throws InvalidDocument with a link without `{title}` or `{details}`, a page image without `{page}` or
     *                         `{title}`, or without four units
     */
    public function __construct(
        public string $link,
        public string $unavailable,
        public array $units,
        public string $decimalSeparator,
        public string $pageImage,
        public string $openViewer,
    ) {
        if (!str_contains($link, '{title}') || !str_contains($link, '{details}')) {
            throw InvalidDocument::because(\sprintf('The text of the link names the document and its details with {title} and {details}; got "%s".', $link));
        }
        if (!str_contains($pageImage, '{page}') || !str_contains($pageImage, '{title}')) {
            throw InvalidDocument::because(\sprintf('The text of a page image names its page and the document with {page} and {title}; got "%s".', $pageImage));
        }
        if (4 !== \count($units)) {
            throw InvalidDocument::because(\sprintf('A size is written in bytes, kilo, mega or giga: four units; got %d.', \count($units)));
        }
    }

    public static function english(): self
    {
        return new self(
            'Download “{title}” ({details})',
            'This browser does not show PDF documents in the page: the link below opens this one.',
            ['B', 'kB', 'MB', 'GB'],
            '.',
            'Page {page} of “{title}”',
            'Show the document in the page',
        );
    }

    public static function french(): self
    {
        return new self(
            'Télécharger «'.self::NO_BREAK.'{title}'.self::NO_BREAK.'» ({details})',
            'Ce navigateur n’affiche pas les documents PDF dans la page'.self::NO_BREAK.': le lien ci-dessous ouvre celui-ci.',
            ['o', 'ko', 'Mo', 'Go'],
            ',',
            'Page {page} de «'.self::NO_BREAK.'{title}'.self::NO_BREAK.'»',
            'Afficher le document dans la page',
        );
    }

    /**
     * A size in SI units, as storage and networks count them: whole bytes, then one decimal.
     */
    public function size(int $bytes): string
    {
        if ($bytes < 1000) {
            return $bytes.self::NO_BREAK.$this->units[0];
        }
        $value = $bytes / 1000;
        $unit = 1;
        // Rounded first, so 999 950 bytes reads 1.0 MB rather than 1000.0 kB.
        while (round($value, 1) >= 1000 && $unit < 3) {
            $value /= 1000;
            ++$unit;
        }

        return number_format($value, 1, $this->decimalSeparator, '').self::NO_BREAK.$this->units[$unit];
    }

    public function link(DocumentFormat $format, string $title, ?int $byteSize): string
    {
        $details = null === $byteSize ? $format->label() : $format->label().', '.$this->size($byteSize);

        return strtr($this->link, ['{title}' => $title, '{details}' => $details]);
    }

    public function pageImage(string $title, int $page): string
    {
        return strtr($this->pageImage, ['{title}' => $title, '{page}' => $page]);
    }

    /**
     * The text alternative of a page with its title filled in and `{page}` left for the scripted viewer.
     */
    public function pageTemplate(string $title): string
    {
        return strtr($this->pageImage, ['{title}' => $title]);
    }
}
