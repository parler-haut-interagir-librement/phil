<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Term::class)]
final class TermTest extends TestCase
{
    public function testATermKeepsItsScopeAndEntry(): void
    {
        $entry = GlossaryEntry::create(null, 'ISBN', 'An identifier.', ['ISBNs'], ['Isbn'], 'International Standard Book Number', true, false, 'fr');
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $term = new Term(GlossaryScope::of('library', 'fr'), $entry, $at);

        self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $term->id());
        self::assertEquals(GlossaryScope::of('library', 'fr'), $term->scope());
        self::assertSame('isbn', $term->slug());
        self::assertEquals($entry, $term->entry());
        self::assertSame($at, $term->updatedAt());
    }

    public function testARevisionReplacesTheEntryAndKeepsTheIdentifier(): void
    {
        $term = new Term(GlossaryScope::of('default', 'en'), GlossaryEntry::create(null, 'Book', 'Pages.'), new DateTimeImmutable('2026-12-01 10:00:00 UTC'));
        $id = $term->id();
        $later = new DateTimeImmutable('2026-12-02 10:00:00 UTC');
        $revised = GlossaryEntry::create('volume', 'Volume', 'Bound pages.', ['volumes']);

        $term->revise($revised, $later);

        self::assertSame($id, $term->id());
        self::assertSame('volume', $term->slug());
        self::assertEquals($revised, $term->entry());
        self::assertSame($later, $term->updatedAt());
    }

    public function testTwoTermsHaveTwoIdentifiers(): void
    {
        $entry = GlossaryEntry::create(null, 'Book', 'Pages.');
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');

        self::assertNotSame(new Term(GlossaryScope::of('default', 'en'), $entry, $at)->id(), new Term(GlossaryScope::of('default', 'en'), $entry, $at)->id());
    }
}
