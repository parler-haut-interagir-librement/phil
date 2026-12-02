<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Application;

use Phil\GlossaryBundle\Application\Audit\Conflict;
use Phil\GlossaryBundle\Application\Audit\ConflictKind;
use Phil\GlossaryBundle\Application\Audit\GlossaryAudit;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Tests\Unit\Fixture\Entries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GlossaryAudit::class)]
#[CoversClass(Conflict::class)]
final class GlossaryAuditTest extends TestCase
{
    public function testAGlossaryWithoutConflict(): void
    {
        self::assertSame([], GlossaryAudit::conflicts(Entries::library()));
        self::assertSame([], GlossaryAudit::conflicts([]));
    }

    public function testTwoTermsSharingASpelling(): void
    {
        $conflicts = GlossaryAudit::conflicts([
            GlossaryEntry::create('zebra', 'Zebra', 'Stripes.', ['crossing']),
            GlossaryEntry::create('cross', 'Crossing', 'A way over.'),
            GlossaryEntry::create('walk', 'Walk', 'Steps.', ['CROSSING']),
        ]);

        self::assertEquals([new Conflict('crossing', ConflictKind::SharedSpelling, ['cross', 'walk', 'zebra'])], $conflicts);
    }

    public function testCaseSensitiveSpellingsDifferingInCaseDoNotConflict(): void
    {
        self::assertSame([], GlossaryAudit::conflicts([
            GlossaryEntry::create('agency', 'NASA', 'Space.', caseSensitive: true),
            GlossaryEntry::create('word', 'Nasa', 'A word.', caseSensitive: true),
        ]));

        self::assertEquals([new Conflict('NASA', ConflictKind::SharedSpelling, ['agency', 'word'])], GlossaryAudit::conflicts([
            GlossaryEntry::create('agency', 'NASA', 'Space.', caseSensitive: true),
            GlossaryEntry::create('word', 'NASA', 'A word.', caseSensitive: true),
        ]));

        self::assertCount(1, GlossaryAudit::conflicts([
            GlossaryEntry::create('agency', 'NASA', 'Space.', caseSensitive: true),
            GlossaryEntry::create('word', 'nasa', 'A word.'),
        ]));
    }

    public function testASpellingOneTermCorrectsAndAnotherLinksFrom(): void
    {
        $conflicts = GlossaryAudit::conflicts([
            GlossaryEntry::create('banq', 'BAnQ', 'Library.', discouraged: ['BANQ'], caseSensitive: true),
            GlossaryEntry::create('bank', 'Bank', 'Money.', ['banq']),
            GlossaryEntry::create('quebec', 'BANQ', 'Other.', caseSensitive: true),
        ]);

        // Bank links from "banq" without case: it shares BAnQ's and BANQ's spellings too.
        self::assertEquals([
            new Conflict('BANQ', ConflictKind::CorrectedSpellingLinks, ['bank', 'banq', 'quebec']),
            new Conflict('BAnQ', ConflictKind::SharedSpelling, ['bank', 'banq', 'quebec']),
        ], $conflicts);
    }

    public function testACaseSensitiveLinkedSpellingDifferingFromTheCorrectedOneDoesNotConflict(): void
    {
        self::assertSame([], GlossaryAudit::conflicts([
            GlossaryEntry::create('banq', 'BAnQ', 'Library.', discouraged: ['BANQ'], caseSensitive: true),
            GlossaryEntry::create('other', 'Banq', 'Other.', caseSensitive: true),
        ]));
    }

    public function testTheConflictsAreSortedBySpellingThenKind(): void
    {
        $conflicts = GlossaryAudit::conflicts([
            GlossaryEntry::create('b', 'Beta', 'B.', ['alpha'], ['zeta']),
            GlossaryEntry::create('a', 'Alpha', 'A.'),
            GlossaryEntry::create('z', 'Zeta', 'Z.', ['beta']),
        ]);

        self::assertSame(
            [['alpha', ConflictKind::SharedSpelling], ['Beta', ConflictKind::SharedSpelling], ['zeta', ConflictKind::CorrectedSpellingLinks]],
            array_map(static fn (Conflict $conflict): array => [$conflict->spelling, $conflict->kind], $conflicts),
        );
    }

    public function testConflictKindsHaveStableValues(): void
    {
        self::assertSame('shared_spelling', ConflictKind::SharedSpelling->value);
        self::assertSame('corrected_spelling_links', ConflictKind::CorrectedSpellingLinks->value);
    }

    public function testSpellingsCompareTheirCaseInUnicode(): void
    {
        self::assertEquals([new Conflict('Été', ConflictKind::SharedSpelling, ['a', 'b'])], GlossaryAudit::conflicts([
            GlossaryEntry::create('a', 'Été', 'A.'),
            GlossaryEntry::create('b', 'été', 'B.'),
        ]));
        self::assertEquals([new Conflict('ÉTÉ', ConflictKind::CorrectedSpellingLinks, ['a', 'b'])], GlossaryAudit::conflicts([
            GlossaryEntry::create('a', 'Summer', 'A.', discouraged: ['ÉTÉ']),
            GlossaryEntry::create('b', 'été', 'B.'),
        ]));
    }

    public function testATermIsNotInConflictWithItself(): void
    {
        self::assertSame([], GlossaryAudit::conflicts([GlossaryEntry::create('x', 'Banq', 'Library.', discouraged: ['BANQ'])]));
    }

    public function testTheSlugsOfAConflictAreStrings(): void
    {
        $conflicts = GlossaryAudit::conflicts([
            GlossaryEntry::create('2025', 'Same', 'A.'),
            GlossaryEntry::create('2024', 'same', 'B.'),
        ]);

        self::assertCount(1, $conflicts);
        self::assertSame(['2024', '2025'], $conflicts[0]->slugs);
    }

    public function testTheConflictsAreSortedWithoutRegardToTheCaseOfAccentedLetters(): void
    {
        $late = [GlossaryEntry::create('a1', 'Éz', 'A.'), GlossaryEntry::create('a2', 'éz', 'A.')];
        $early = [GlossaryEntry::create('b1', 'éa', 'B.'), GlossaryEntry::create('b2', 'ÉA', 'B.')];

        foreach ([[...$late, ...$early], [...$early, ...$late]] as $entries) {
            self::assertSame(['éa', 'Éz'], array_map(static fn (Conflict $conflict): string => $conflict->spelling, GlossaryAudit::conflicts($entries)));
        }
    }

    public function testATermListedTwiceIsNamedOnce(): void
    {
        self::assertEquals([
            new Conflict('BANQ', ConflictKind::CorrectedSpellingLinks, ['banq', 'dup']),
            new Conflict('BAnQ', ConflictKind::SharedSpelling, ['banq', 'dup']),
        ], GlossaryAudit::conflicts([
            GlossaryEntry::create('banq', 'BAnQ', 'Library.', discouraged: ['BANQ']),
            GlossaryEntry::create('dup', 'Banq', 'One.'),
            GlossaryEntry::create('dup', 'banq', 'Two.'),
        ]));
    }
}
