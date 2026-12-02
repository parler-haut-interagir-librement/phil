<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Domain;

use Phil\GlossaryBundle\Domain\Exception\InvalidTerm;
use Phil\GlossaryBundle\Domain\ValueObject\TermSlug;
use Phil\GlossaryBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TermSlug::class)]
final class TermSlugTest extends TestCase
{
    use AssertsThrown;

    public function testASlugKeepsItsValue(): void
    {
        $slug = TermSlug::of('isbn-13');

        self::assertSame('isbn-13', $slug->value);
        self::assertSame('isbn-13', (string) $slug);
        self::assertTrue($slug->equals(TermSlug::of('isbn-13')));
        self::assertFalse($slug->equals(TermSlug::of('isbn')));
    }

    public function testTheLongestSlugIsAHundredCharacters(): void
    {
        self::assertSame(100, \strlen(TermSlug::of('a'.str_repeat('b', 99))->value));

        $this->expectException(InvalidTerm::class);
        TermSlug::of('a'.str_repeat('b', 100));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['ISBN'];
        yield 'leading hyphen' => ['-isbn'];
        yield 'space' => ['isbn 13'];
        yield 'trailing newline' => ["isbn\n"];
        yield 'underscore' => ['isbn_13'];
    }

    #[DataProvider('refused')]
    public function testARefusedSlug(string $value): void
    {
        self::assertThrown(InvalidTerm::class, 'A term slug is 1 to 100', static fn (): mixed => TermSlug::of($value));
    }

    public function testASlugFromALabelIsFoldedToAscii(): void
    {
        self::assertSame('isbn-13', TermSlug::fromLabel('ISBN-13')->value);
        self::assertSame('societe-d-etat', TermSlug::fromLabel('Société d’État', 'fr')->value);
        self::assertSame('ueber', TermSlug::fromLabel('Über', 'de')->value);
    }

    public function testASlugFromALongLabelIsCutWithoutATrailingHyphen(): void
    {
        $slug = TermSlug::fromLabel(str_repeat('a', 99).' bc');

        self::assertSame(str_repeat('a', 99), $slug->value);
    }

    public function testALabelWithoutLettersHasNoSlug(): void
    {
        $this->expectException(InvalidTerm::class);
        TermSlug::fromLabel('…');
    }

    /**
     * Fifty distinct letters outside ASCII, to see where a message is cut.
     */
    private static function letters(): string
    {
        return implode('', array_map(static fn (int $i): string => mb_chr(0x100 + $i), range(0, 49)));
    }

    public function testTheMessageQuotesTheFirstFortyCharacters(): void
    {
        self::assertThrown(
            InvalidTerm::class,
            'starting with a letter or a digit; "'.implode('', array_map(static fn (int $i): string => mb_chr(0x100 + $i), range(0, 39))).'" is not.',
            static fn (): mixed => TermSlug::of(self::letters()),
        );
    }
}
