<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Audit;

use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;

/**
 * Lists the spellings the terms of a glossary get in each other's way over, for an editor to settle before the texts
 * link to the wrong term: two terms linked from the same spelling, and a spelling one term corrects that another links
 * from. Spellings compare as the matcher compares them: without case unless both terms say the case counts.
 */
final readonly class GlossaryAudit
{
    /**
     * @param list<GlossaryEntry> $entries
     *
     * @return list<Conflict> by spelling, its case aside, then by kind
     */
    public static function conflicts(array $entries): array
    {
        /** @var array<string, non-empty-list<array{string, bool, string}>> $linked spelling, case-sensitive, slug; by lowercase spelling */
        $linked = [];

        foreach ($entries as $entry) {
            foreach ($entry->linkedSpellings() as $spelling) {
                $linked[mb_strtolower($spelling->text)][] = [$spelling->text, $entry->caseSensitive, $entry->slug->value];
            }
        }

        $conflicts = [];

        foreach ($linked as $spellings) {
            $slugs = self::clashing($spellings);

            if ([] !== $slugs) {
                $conflicts[] = new Conflict($spellings[0][0], ConflictKind::SharedSpelling, $slugs);
            }
        }

        foreach ($entries as $entry) {
            foreach ($entry->discouraged as $spelling) {
                $others = array_filter(
                    $linked[mb_strtolower($spelling->text)] ?? [],
                    static fn (array $other): bool => $other[2] !== $entry->slug->value && (!$other[1] || $other[0] === $spelling->text),
                );

                if ([] !== $others) {
                    $slugs = array_unique([$entry->slug->value, ...array_column($others, 2)]);
                    sort($slugs, \SORT_STRING);
                    $conflicts[] = new Conflict($spelling->text, ConflictKind::CorrectedSpellingLinks, $slugs);
                }
            }
        }

        usort($conflicts, static fn (Conflict $a, Conflict $b): int => [mb_strtolower($a->spelling), $a->spelling, $a->kind->value] <=> [mb_strtolower($b->spelling), $b->spelling, $b->kind->value]);

        return $conflicts;
    }

    /**
     * The slugs of the terms whose spellings meet: any two, unless both compare their case and differ in it.
     *
     * @param non-empty-list<array{string, bool, string}> $spellings
     *
     * @return list<string> none when no two of the spellings meet
     */
    private static function clashing(array $spellings): array
    {
        $slugs = [];

        foreach ($spellings as [$text, $caseSensitive, $slug]) {
            foreach ($spellings as [$otherText, $otherCaseSensitive, $otherSlug]) {
                if ($slug !== $otherSlug && (!$caseSensitive || !$otherCaseSensitive || $text === $otherText)) {
                    $slugs[$slug] = true;
                    $slugs[$otherSlug] = true;
                }
            }
        }

        $slugs = array_map(strval(...), array_keys($slugs));
        sort($slugs, \SORT_STRING);

        return $slugs;
    }
}
