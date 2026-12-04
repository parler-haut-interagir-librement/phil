<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use Phil\Invitations\EmailAddress;
use Phil\Invitations\Exception\InvalidInvitation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmailAddress::class)]
final class EmailAddressTest extends TestCase
{
    public function testTheAddressIsLowercasedAndTrimmed(): void
    {
        $address = EmailAddress::of('  Ada.Lovelace+Club@Example.ORG ');

        self::assertSame('ada.lovelace+club', $address->local);
        self::assertSame('example.org', $address->domain);
        self::assertSame('ada.lovelace+club@example.org', $address->toString());
    }

    public function testAnInternationalDomainIsWrittenInPunycode(): void
    {
        self::assertSame('élise@xn--bcher-kva.example', EmailAddress::of('Élise@BÜCHER.example')->toString());
    }

    public function testTheDumpShowsTheDomainOnly(): void
    {
        self::assertSame(['domain' => 'example.org'], EmailAddress::of('ada@example.org')->__debugInfo());
    }

    public function testTheLimitsAreInclusive(): void
    {
        $local = str_repeat('a', 64);
        $domain = str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 61);

        self::assertSame(254, \strlen($local.'@'.$domain));
        self::assertSame($local.'@'.$domain, EmailAddress::of($local.'@'.$domain)->toString());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces only' => ['   '];
        yield 'no at sign' => ['ada.example.org'];
        yield 'at sign first' => ['@example.org'];
        yield 'at sign last' => ['ada@'];
        yield 'two at signs' => ['ada@lovelace@example.org'];
        yield 'inner space' => ['ada lovelace@example.org'];
        yield 'quoted local part' => ['"ada"@example.org'];
        yield 'comment' => ['ada(work)@example.org'];
        yield 'angle brackets' => ['<ada@example.org>'];
        yield 'comma' => ['ada,b@example.org'];
        yield 'semicolon' => ['ada;b@example.org'];
        yield 'colon' => ['ada:b@example.org'];
        yield 'square brackets' => ['ada@[192.0.2.1]'];
        yield 'backslash' => ['ad\\a@example.org'];
        yield 'control character' => ["ada\x01@example.org"];
        yield 'invalid utf-8' => ["ad\xC3a@example.org"];
        yield 'leading dot' => ['.ada@example.org'];
        yield 'trailing dot' => ['ada.@example.org'];
        yield 'two dots' => ['ada..b@example.org'];
        yield 'local part of 65 bytes' => [str_repeat('a', 65).'@example.org'];
        yield 'longer than 254 bytes' => [str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 62)];
        yield 'single label' => ['ada@localhost'];
        yield 'numeric top-level label' => ['ada@example.123'];
        yield 'ip address' => ['ada@192.0.2.1'];
        yield 'slash in domain' => ['ada@example.org/path'];
        yield 'port' => ['ada@example.org:25'];
        yield 'percent' => ['ada@exa%6dple.org'];
        yield 'hyphen at label start' => ['ada@-example.org'];
        yield 'hyphen at label end' => ['ada@example-.org'];
        yield 'empty label' => ['ada@example..org'];
    }

    #[DataProvider('refused')]
    public function testTheAddressIsRefused(string $address): void
    {
        $this->expectException(InvalidInvitation::class);

        EmailAddress::of($address);
    }

    public function testTheMessagesNameTheRule(): void
    {
        foreach (['' => 'An email address is 1 to 254 bytes', 'ada' => 'a local part of 1 to 64 bytes', 'ada@' => 'a local part of 1 to 64 bytes', '.a@example.org' => 'no dot at its ends', 'a@x' => 'is not a domain name'] as $address => $message) {
            try {
                EmailAddress::of($address);
                self::fail('Refused: '.$address);
            } catch (InvalidInvitation $invalidInvitation) {
                self::assertStringContainsString($message, $invalidInvitation->getMessage());
            }
        }
    }

    public function testADomainIsReadAlone(): void
    {
        self::assertSame('example.org', EmailAddress::domain('EXAMPLE.org'));
        self::assertSame('a-b.example', EmailAddress::domain('a-b.example'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedDomains(): iterable
    {
        yield 'empty' => ['', 'is not a domain name.'];
        yield 'question mark' => ['example.org?x', 'is not a domain name.'];
        yield 'hash' => ['example.org#x', 'is not a domain name.'];
        yield 'at sign' => ['a@example.org', 'is not a domain name.'];
        yield 'space' => ['exa mple.org', 'is not a domain name.'];
        yield 'not parsed' => ['exa^mple.org', 'is not a domain name.'];
        yield 'too long' => [str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 63).'.ef', 'is not a domain name.'];
        yield 'single label' => ['example', 'is not a domain name.'];
        yield 'ip address' => ['192.0.2.1', 'is not a domain name.'];
        yield 'port' => ['example.org:8080', 'is not a domain name.'];
        yield 'slash' => ['example.org/x', 'is not a domain name.'];
        yield 'percent' => ['exa%6dple.org', 'is not a domain name.'];
        yield 'backslash' => ['example.org\\x', 'is not a domain name.'];
        yield 'tab' => ["example.org\t", 'is not a domain name.'];
    }

    #[DataProvider('refusedDomains')]
    public function testADomainIsRefused(string $domain, string $message): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains($message);

        EmailAddress::domain($domain);
    }
}
