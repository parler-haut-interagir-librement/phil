<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Domain;

use Phil\InboundMailBundle\Domain\Address;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Address::class)]
final class AddressTest extends TestCase
{
    public function testAnAddressIsLoweredAndUnbracketed(): void
    {
        self::assertSame('ada.l+x@mail.example.org', Address::normalize(' <Ada.L+X@Mail.Example.ORG> '));
        self::assertSame("o'hara_#~@example.org", Address::normalize("o'hara_#~@example.org"));
        self::assertSame('a@b', Address::normalize('a@b'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notAddresses(): iterable
    {
        yield 'no at sign' => ['example.org'];
        yield 'empty local' => ['@example.org'];
        yield 'empty domain' => ['ada@'];
        yield 'space' => ['a da@example.org'];
        yield 'quote' => ['"ada"@example.org'];
        yield 'comma' => ['a,b@example.org'];
        yield 'two at signs in the local part' => ['a@b@example.org'];
        yield 'local of 65' => [str_repeat('a', 65).'@example.org'];
        yield 'domain label with underscore' => ['ada@ex_ample.org'];
        yield 'domain ending in a dot' => ['ada@example.org.'];
        yield 'domain starting with a hyphen' => ['ada@-example.org'];
        yield 'label ending with a hyphen' => ['ada@example-.org'];
        yield 'label of 64' => ['ada@'.str_repeat('a', 64).'.org'];
        yield 'domain of 254' => ['ada@'.str_repeat('a.', 126).'ab'];
        yield 'one bracket only' => ['<ada@example.org'];
        yield 'empty' => [''];
    }

    #[DataProvider('notAddresses')]
    public function testWhatIsNotAnAddress(string $address): void
    {
        self::assertNull(Address::normalize($address));
    }

    public function testTheLongestAddress(): void
    {
        $address = str_repeat('a', 64).'@'.str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 61);

        self::assertSame($address, Address::normalize($address));
        self::assertSame(253, \strlen(Address::domain($address)));
    }

    public function testTheParts(): void
    {
        self::assertSame('a+b', Address::local('a+b@example.org'));
        self::assertSame('example.org', Address::domain('a+b@example.org'));
        self::assertTrue(Address::isDomain('mail.example.org'));
        self::assertFalse(Address::isDomain('Example.org'));
        self::assertFalse(Address::isDomain(''));
    }
}
