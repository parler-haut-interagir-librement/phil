<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Domain;

use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmailAddress::class)]
#[CoversClass(InvalidAbandonedCart::class)]
final class EmailAddressTest extends TestCase
{
    public function testTheDomainIsLowercasedAndTheLocalPartKept(): void
    {
        $address = EmailAddress::fromString('Ann.Lee@Example.ORG');

        self::assertSame('Ann.Lee@example.org', $address->value);
        self::assertSame('Ann.Lee@example.org', (string) $address);
    }

    public function testTheLastAtSignSeparatesTheDomain(): void
    {
        self::assertSame('"a@b"@example.org', EmailAddress::fromString('"a@b"@EXAMPLE.org')->value);
    }

    public function testALocalPartOutsideAsciiIsTaken(): void
    {
        self::assertSame('josée@example.org', EmailAddress::fromString('josée@Example.org')->value);
    }

    public function testTwoSpellingsOfTheSameDomainAreEqualButNotTwoLocalParts(): void
    {
        self::assertTrue(EmailAddress::fromString('ann@example.org')->equals(EmailAddress::fromString('ann@EXAMPLE.org')));
        self::assertFalse(EmailAddress::fromString('ann@example.org')->equals(EmailAddress::fromString('Ann@example.org')));
    }

    public function testTheLongestAddressIsTaken(): void
    {
        $address = str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 57).'.org';

        self::assertSame(254, \strlen($address));
        self::assertSame($address, EmailAddress::fromString($address)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'empty' => [''];
        yield 'no at sign' => ['ann.example.org'];
        yield 'a space around' => [' ann@example.org'];
        yield 'a line break' => ["ann@example.org\n"];
        yield 'two addresses' => ['ann@example.org, bob@example.org'];
        yield 'one octet too long' => [str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 58).'.org'];
    }

    #[DataProvider('refused')]
    public function testAnythingButOneAddressIsRefusedWithoutBeingQuoted(string $address): void
    {
        $this->expectException(InvalidAbandonedCart::class);
        $this->expectExceptionMessageIs('Not an email address of 254 octets at most.');

        EmailAddress::fromString($address);
    }
}
