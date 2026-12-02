<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Application;

use Phil\GlossaryBundle\Application\CompiledGlossary;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Tests\Unit\Fixture\Entries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CompiledGlossary::class)]
final class CompiledGlossaryTest extends TestCase
{
    public function testTheEntriesAreInTheAlphabeticalOrderOfTheLocale(): void
    {
        $compiled = CompiledGlossary::compile([
            GlossaryEntry::create('zone', 'zone', 'Z.'),
            GlossaryEntry::create('ecole', 'École', 'E.'),
            GlossaryEntry::create('abri', 'abri', 'A.'),
            GlossaryEntry::create('eau-2', 'Eau', 'Again.'),
            GlossaryEntry::create('eau', 'Eau', 'W.'),
            GlossaryEntry::create('bz', 'Bz', 'B.'),
            GlossaryEntry::create('ba', 'ba', 'B.'),
        ], 'fr');

        self::assertSame(['abri', 'ba', 'bz', 'eau', 'eau-2', 'ecole', 'zone'], array_map(static fn (GlossaryEntry $entry): string => $entry->slug->value, $compiled->entries));
    }

    public function testTheMatchersAndTheEntries(): void
    {
        $compiled = CompiledGlossary::compile(Entries::library(), 'en');

        self::assertCount(1, $compiled->linking->find('ISBN'));
        self::assertCount(1, $compiled->correcting->find('BANQ'));
        self::assertSame('ISBN-13', $compiled->entry('isbn-13')?->label->text);
        self::assertNull($compiled->entry('nothing'));
    }

    public function testAnEmptyGlossary(): void
    {
        $compiled = CompiledGlossary::compile([], 'en');

        self::assertSame([], $compiled->entries);
        self::assertTrue($compiled->linking->isEmpty());
    }
}
