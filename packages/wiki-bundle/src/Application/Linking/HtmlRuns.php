<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application\Linking;

/**
 * The runs of text of an inline HTML string that a link may be put in or read from: outside the tags, outside the
 * content of the elements skipped — a link, code, preformatted text — and outside the `[[ ]]` links already written.
 */
final class HtmlRuns
{
    /** The elements whose content is never linked. */
    public const array SKIPPED = ['a', 'code', 'kbd', 'pre', 'samp', 'script', 'style'];

    private const string PARTS = '/<!--.*?-->|<\/?([A-Za-z][A-Za-z0-9-]*)\b[^>]*>|\[\[[^\[\]\n]*\]\]/s';

    private function __construct()
    {
    }

    /**
     * Each run as its offset in bytes and its text.
     *
     * @param bool $links whether the `[[ ]]` links are runs too, for the renderer that turns them into anchors
     *
     * @return list<array{int, string}>
     */
    public static function of(string $html, bool $links = false): array
    {
        preg_match_all(self::PARTS, $html, $parts, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL);
        $runs = [];
        $copied = 0;
        $skipped = 0;

        foreach ($parts as $part) {
            [$whole, $offset] = $part[0];
            $whole = (string) $whole;

            if (0 === $skipped && $offset > $copied) {
                $runs[] = [$copied, substr($html, $copied, $offset - $copied)];
            }

            $copied = $offset + \strlen($whole);
            $name = isset($part[1][0]) ? strtolower($part[1][0]) : null;

            if (null === $name) {
                if ($links && 0 === $skipped && str_starts_with($whole, '[[')) {
                    $runs[] = [$offset, $whole];
                }

                continue;
            }

            if (\in_array($name, self::SKIPPED, true) && !str_ends_with($whole, '/>')) {
                $skipped = max(0, $skipped + (str_starts_with($whole, '</') ? -1 : 1));
            }
        }

        if (0 === $skipped && $copied < \strlen($html)) {
            $runs[] = [$copied, substr($html, $copied)];
        }

        return $runs;
    }
}
