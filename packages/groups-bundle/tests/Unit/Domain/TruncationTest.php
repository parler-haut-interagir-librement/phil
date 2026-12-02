<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\Identifier;
use Phil\GroupsBundle\Domain\ValueObject\Occurrence;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(Occurrence::class)]
final class TruncationTest extends TestCase
{
    use AssertsThrown;

    private const string LONG = 'Aé';

    public function testAnIdentifierIsQuotedOnFortyCharacters(): void
    {
        $bad = str_repeat(self::LONG, 50);

        self::assertThrown(InvalidGroup::class, \sprintf('A group identifier is a ULID of 26 characters; "%s" is not.', str_repeat(self::LONG, 20)), static fn (): string => Identifier::id($bad, 'group'));
    }

    public function testASlugIsQuotedOnEightyCharacters(): void
    {
        $bad = str_repeat(self::LONG, 60);

        self::assertThrown(InvalidGroup::class, \sprintf('"%s" is not.', str_repeat(self::LONG, 40)), static fn (): string => Identifier::slug($bad));
    }

    public function testAKeyIsQuotedOnFortyCharacters(): void
    {
        $bad = str_repeat(self::LONG, 50);

        self::assertThrown(InvalidGroup::class, \sprintf('"%s" is not.', str_repeat(self::LONG, 20)), static fn (): string => Occurrence::checkKey($bad));
    }

    public function testTheKeyOfAnOccurrenceIsPublicAndInUtc(): void
    {
        self::assertSame('2026-12-09T00:00:00Z', Occurrence::keyOf(new DateTimeImmutable('2026-12-08 19:00 America/Toronto')));
    }

    public function testLettersWithAccentsAreNotControlCharacters(): void
    {
        self::assertSame('Åland', Identifier::line('Åland', 20, 'name'));
        self::assertSame("Åland\nÅ", Identifier::description("Åland\nÅ"));
    }
}
