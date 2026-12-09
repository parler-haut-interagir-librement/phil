<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Domain\Rectification;

use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Domain\Rectification\RectificationLink;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RectificationLink::class)]
final class RectificationLinkTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function safeAddresses(): iterable
    {
        yield 'a path' => ['/account/profile'];
        yield 'the root' => ['/'];
        yield 'a path with a query' => ['/account?tab=address#postal'];
        yield 'https' => ['https://account.example.org/profile'];
        yield 'http, in capitals' => ['HTTP://example.org'];
        yield 'a host and a query' => ['https://example.org?tab=1'];
        yield 'a host and a fragment' => ['https://example.org#me'];
        yield 'a port' => ['https://example.org:8443/me'];
        yield 'the longest address' => ['/'.str_repeat('a', RectificationLink::MAX_URL_BYTES - 1)];
    }

    #[DataProvider('safeAddresses')]
    public function testALinkLeadsToAPathOfTheSiteOrAnHttpAddress(string $url): void
    {
        $link = new RectificationLink(ModuleName::fromString('members'), 'Profile', $url);

        self::assertSame('members', $link->module->value);
        self::assertSame('Profile', $link->label);
        self::assertSame($url, $link->url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeAddresses(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'data' => ['data:text/html,x'];
        yield 'protocol-relative' => ['//evil.example/profile'];
        yield 'a relative path' => ['account/profile'];
        yield 'empty' => [''];
        yield 'a backslash' => ['/\evil.example'];
        yield 'a space' => ['/account profile'];
        yield 'a line break' => ["/account\nprofile"];
        yield 'a tab before the scheme' => ["\thttps://example.org"];
        yield 'a credential' => ['https://user@evil.example'];
        yield 'no host' => ['https:///profile'];
        yield 'a scheme without slashes' => ['https:example.org'];
        yield 'ftp' => ['ftp://example.org/'];
        yield 'text after the address' => ["https://example.org\x7F"];
        yield 'too long' => ['/'.str_repeat('a', RectificationLink::MAX_URL_BYTES)];
    }

    #[DataProvider('unsafeAddresses')]
    public function testAnAddressThatCouldRunOrLeaveTheSiteIsRefused(string $url): void
    {
        $this->expectException(InvalidPrivacyValue::class);
        $this->expectExceptionMessageIsOrContains('The rectification link of members is a path of the site, such as "/account/profile", or an http or https address.');

        new RectificationLink(ModuleName::fromString('members'), 'Profile', $url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badLabels(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'two lines' => ["Profile\nAddress"];
        yield 'a delete character' => ["Profile\x7F"];
        yield 'too long' => [str_repeat('a', RectificationLink::MAX_LABEL_BYTES + 1)];
    }

    #[DataProvider('badLabels')]
    public function testALinkIsNamedOnOneLine(string $label): void
    {
        $this->expectException(InvalidPrivacyValue::class);
        $this->expectExceptionMessageIsOrContains('The rectification link of members is named in 1 to 200 bytes, on one line.');

        new RectificationLink(ModuleName::fromString('members'), $label, '/account');
    }

    public function testTheLongestLabelIsAccepted(): void
    {
        self::assertSame(200, \strlen(new RectificationLink(ModuleName::fromString('members'), str_repeat('a', 200), '/account')->label));
    }
}
