<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Tests\Unit;

use DateTimeImmutable;
use Phil\ReleaseNotes\Category;
use Phil\ReleaseNotes\Changelog;
use Phil\ReleaseNotes\NoteLine;
use Phil\ReleaseNotes\ReleaseNote;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Changelog::class)]
final class ChangelogTest extends TestCase
{
    public function testTheNotesAreGroupedByCategoryInTheOrderGiven(): void
    {
        $notes = [
            $this->note('Dates in the past are refused.', Category::Fixed),
            $this->note('A new calendar.', Category::New),
            $this->note('Times in the past are refused.', Category::Fixed),
            $this->note('A new map.', Category::New),
        ];

        self::assertSame(<<<'MARKDOWN'
            ### Added

            - A new calendar.
            - A new map.

            ### Fixed

            - Dates in the past are refused.
            - Times in the past are refused.

            MARKDOWN, Changelog::section($notes));
    }

    public function testHeadingsAndTheirLevelMayBeAnApplicationsOwn(): void
    {
        $notes = [$this->note('Plus rapide.', Category::Improved), $this->note('Nouveau.', Category::New), $this->note('Corrigé.', Category::Fixed)];

        self::assertSame(
            "## Ajouté\n\n- Nouveau.\n\n## Modifié\n\n- Plus rapide.\n\n## Fixed\n\n- Corrigé.\n",
            Changelog::section($notes, ['new' => 'Ajouté', 'improved' => 'Modifié'], '##'),
        );
    }

    public function testNoNoteMakesNoSection(): void
    {
        self::assertSame('', Changelog::section([]));
    }

    public function testAnImprovementIsAChange(): void
    {
        self::assertSame("### Changed\n\n- Faster.\n", Changelog::section([$this->note('Faster.', Category::Improved)]));
    }

    private function note(string $text, Category $category): ReleaseNote
    {
        return new ReleaseNote(new NoteLine($text, $category), 'en', new DateTimeImmutable('2026-12-05'));
    }
}
