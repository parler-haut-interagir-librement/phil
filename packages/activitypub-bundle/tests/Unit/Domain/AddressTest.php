<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Domain;

use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Address::class)]
#[CoversClass(InvalidDocument::class)]
final class AddressTest extends TestCase
{
    public function testAnAddressIsNormalised(): void
    {
        $address = Address::of('https://Remote.EXAMPLE:443/users/bob?page=2#main-key');

        self::assertSame('https://remote.example/users/bob?page=2#main-key', $address->value);
        self::assertSame('remote.example', $address->host);
        self::assertSame('/users/bob?page=2', $address->target);
        self::assertSame('https://remote.example/users/bob?page=2', $address->document());
    }

    public function testTheHostKeepsAPortOtherThanTheDefault(): void
    {
        self::assertSame('remote.example:8443', Address::of('https://remote.example:8443/inbox')->host);
    }

    public function testTheTargetOfABareHostIsItsRoot(): void
    {
        $address = Address::of('https://remote.example');

        self::assertSame('/', $address->target);
        self::assertSame('https://remote.example/', $address->document());
    }

    public function testAnEmptyQueryIsKept(): void
    {
        self::assertSame('/inbox?', Address::of('https://remote.example/inbox?')->target);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'plain http' => ['http://remote.example/users/bob'];
        yield 'not an address' => ['bob'];
        yield 'another scheme' => ['acct:bob@remote.example'];
        yield 'http to a host that looks like localhost' => ['http://localhost.evil.example/'];
        yield 'http to the loopback address' => ['http://127.0.0.1/'];
        yield 'another scheme to localhost' => ['ftp://localhost/'];
    }

    #[DataProvider('refused')]
    public function testAnAddressOtherThanHttpsIsRefused(string $value): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The "inbox" of the document, "%s", is not an https address.', $value));

        Address::of($value, 'inbox');
    }

    public function testALongAddressIsCutInTheMessage(): void
    {
        $long = 'x'.str_repeat('é', 100);

        self::assertSame('The "id" of the document, "'.str_repeat('a', 200).'", is not an https address.', InvalidDocument::notAnAddress('id', str_repeat('a', 200))->getMessage());
        self::assertSame('The "id" of the document, "x'.str_repeat('a', 199).'…", is not an https address.', InvalidDocument::notAnAddress('id', 'x'.str_repeat('a', 199).'bc')->getMessage());
        self::assertStringEndsWith('…", is not an https address.', InvalidDocument::notAnAddress('id', $long)->getMessage());
    }

    public function testTheOriginOfAHost(): void
    {
        self::assertSame('https://example.com:8443', Address::originOf('example.com:8443'));
        self::assertSame('http://localhost:8000', Address::originOf('localhost:8000'));
    }

    public function testTheLongestAddress(): void
    {
        $value = 'https://remote.example/'.str_repeat('a', 2025);

        self::assertSame(2048, \strlen($value));
        self::assertSame($value, Address::of($value)->value);

        $this->expectException(InvalidDocument::class);

        Address::of($value.'a');
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function origins(): iterable
    {
        yield 'localhost' => ['http://localhost/a', 'http://localhost', true];
        yield 'localhost and its port' => ['http://localhost:8000/a', 'http://localhost:8000', true];
        yield 'a server' => ['https://remote.example/a', 'https://remote.example', false];
        yield 'a server and its port' => ['https://remote.example:8443/a', 'https://remote.example:8443', false];
        yield 'a server that looks like localhost' => ['https://localhost.example/a', 'https://localhost.example', false];
    }

    #[DataProvider('origins')]
    public function testTheOriginAndWhetherItIsLocalhost(string $value, string $origin, bool $localhost): void
    {
        self::assertSame($origin, Address::of($value)->origin());
        self::assertSame($localhost, Address::of($value)->isLocalhost());
    }

    public function testThePropertyIsTheIdByDefault(): void
    {
        $this->expectExceptionMessageIsOrContains('The "id" of the document');

        Address::of('bob');
    }

    public function testEquality(): void
    {
        self::assertTrue(Address::of('https://a.example/x')->equals(Address::of('https://A.example/x')));
        self::assertFalse(Address::of('https://a.example/x')->equals(Address::of('https://a.example/y')));
    }
}
