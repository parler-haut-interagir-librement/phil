<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes;

/**
 * The technical changelog from the same notes as the public panel: a section in the manner of Keep a Changelog, the
 * notes grouped by category — new, improved, fixed — each under its heading, in the order given.
 */
final class Changelog
{
    /** The headings of Keep a Changelog. */
    public const array DEFAULT_HEADINGS = ['new' => 'Added', 'improved' => 'Changed', 'fixed' => 'Fixed'];

    private function __construct()
    {
    }

    /**
     * The section of the notes given, an empty string when there is none.
     *
     * ```markdown
     * ### Added
     *
     * - A new calendar.
     *
     * ### Fixed
     *
     * - Dates in the past are refused.
     * ```
     *
     * @param iterable<ReleaseNote>             $notes
     * @param array<value-of<Category>, string> $headings the heading of each category; one left out keeps Keep a Changelog's
     */
    public static function section(iterable $notes, array $headings = self::DEFAULT_HEADINGS, string $level = '###'): string
    {
        $grouped = [];

        foreach ($notes as $note) {
            $grouped[$note->line->category->value][] = '- '.$note->line->text;
        }

        $blocks = [];

        foreach (Category::cases() as $category) {
            if (isset($grouped[$category->value])) {
                $blocks[] = $level.' '.($headings[$category->value] ?? self::DEFAULT_HEADINGS[$category->value])."\n\n".implode("\n", $grouped[$category->value]);
            }
        }

        return [] === $blocks ? '' : implode("\n\n", $blocks)."\n";
    }
}
