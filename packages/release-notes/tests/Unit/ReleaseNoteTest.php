<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Tests\Unit;

use DateTimeImmutable;
use Phil\ReleaseNotes\Audience;
use Phil\ReleaseNotes\Category;
use Phil\ReleaseNotes\Exception\InvalidReleaseNote;
use Phil\ReleaseNotes\Locale;
use Phil\ReleaseNotes\NoteLine;
use Phil\ReleaseNotes\ReleaseNote;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReleaseNote::class)]
#[CoversClass(Locale::class)]
final class ReleaseNoteTest extends TestCase
{
    public function testANoteKeepsItsLineLocaleAndMomentInUtc(): void
    {
        $line = new NoteLine('Hello.');
        $note = new ReleaseNote($line, 'fr_CA', new DateTimeImmutable('2026-12-05 22:30:00-05:00'));

        self::assertSame($line, $note->line);
        self::assertSame('fr_CA', $note->locale);
        self::assertSame('2026-12-06T03:30:00+00:00', $note->publishedAt->format(\DATE_ATOM));
        self::assertSame(hash('xxh128', "fr_CA\nnew\nmembers\nHello.\n2026-12-06"), $note->id);
    }

    public function testTheSameNoteTheSameDayHasTheSameIdentifier(): void
    {
        $a = new ReleaseNote(new NoteLine('Hello.'), 'fr', new DateTimeImmutable('2026-12-05 08:00:00+00:00'));
        $b = new ReleaseNote(new NoteLine('Hello.'), 'fr', new DateTimeImmutable('2026-12-05 21:00:00+00:00'));

        self::assertSame($a->id, $b->id);
    }

    public function testAnyDifferenceMakesAnotherIdentifier(): void
    {
        $at = new DateTimeImmutable('2026-12-05 08:00:00+00:00');
        $id = new ReleaseNote(new NoteLine('Hello.'), 'fr', $at)->id;

        self::assertNotSame($id, new ReleaseNote(new NoteLine('Hello.'), 'en', $at)->id);
        self::assertNotSame($id, new ReleaseNote(new NoteLine('Hello.', Category::Fixed), 'fr', $at)->id);
        self::assertNotSame($id, new ReleaseNote(new NoteLine('Hello.', audience: Audience::Admins), 'fr', $at)->id);
        self::assertNotSame($id, new ReleaseNote(new NoteLine('Hello!'), 'fr', $at)->id);
        self::assertNotSame($id, new ReleaseNote(new NoteLine('Hello.'), 'fr', $at->modify('+1 day'))->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedLocales(): iterable
    {
        yield 'a tag of BCP 47' => ['fr-CA'];
        yield 'uppercase' => ['FR'];
        yield 'a lowercase region' => ['fr_ca'];
        yield 'empty' => [''];
        yield 'a line break' => ["fr\n"];
    }

    #[DataProvider('refusedLocales')]
    public function testAMalformedLocaleIsRefused(string $locale): void
    {
        $this->expectException(InvalidReleaseNote::class);
        $this->expectExceptionMessageIs('A locale is a language, and maybe a region: "fr" or "fr_CA"; "'.$locale.'" is not.');

        new ReleaseNote(new NoteLine('Hello.'), $locale, new DateTimeImmutable());
    }

    public function testTheMessageCutsALongLocaleToFortyCharacters(): void
    {
        $this->expectExceptionMessageIsOrContains('"'.str_repeat('é', 40).'" is not.');

        Locale::check(str_repeat('é', 50));
    }
}
