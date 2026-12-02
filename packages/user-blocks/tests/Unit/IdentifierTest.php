<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Tests\Unit;

use Phil\UserBlocks\Exception\InvalidUserBlock;
use Phil\UserBlocks\Identifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidUserBlock::class)]
final class IdentifierTest extends TestCase
{
    public function testTheValidIdentifiersComeBackUnchanged(): void
    {
        self::assertSame('member 7 ✓', Identifier::member('member 7 ✓'));
        self::assertSame(str_repeat('m', 191), Identifier::member(str_repeat('m', 191)));
        self::assertSame('7', Identifier::group('7'));
        self::assertSame('forum/section-2:general_1.0', Identifier::group('forum/section-2:general_1.0'));
        self::assertSame(str_repeat('g', 191), Identifier::group(str_repeat('g', 191)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function domains(): iterable
    {
        yield 'plain' => ['example.com', 'example.com'];
        yield 'single label' => ['example', 'example'];
        yield 'uppercase' => ['News.EXAMPLE.com', 'news.example.com'];
        yield 'trailing dot' => ['example.com.', 'example.com'];
        yield 'dashes inside' => ['a-b.x-y-z.ca', 'a-b.x-y-z.ca'];
        yield 'punycode' => ['xn--bcher-kva.example', 'xn--bcher-kva.example'];
        yield 'digits' => ['123.45', '123.45'];
        yield '63 characters label' => [str_repeat('a', 63).'.com', str_repeat('a', 63).'.com'];
        yield '253 characters' => [self::longHost(253), self::longHost(253)];
        yield '253 characters and a dot' => [self::longHost(253).'.', self::longHost(253)];
    }

    #[DataProvider('domains')]
    public function testADomainIsReadInLowercaseWithoutItsTrailingDot(string $domain, string $read): void
    {
        self::assertSame($read, Identifier::domain($domain));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedDomains(): iterable
    {
        yield 'empty' => [''];
        yield 'only a dot' => ['.'];
        yield 'leading dot' => ['.example.com'];
        yield 'empty label' => ['example..com'];
        yield 'leading dash' => ['-example.com'];
        yield 'trailing dash' => ['example-.com'];
        yield 'address' => ['https://example.com/'];
        yield 'port' => ['example.com:80'];
        yield 'not ASCII' => ['bücher.example'];
        yield 'underscore' => ['my_host.example'];
        yield 'space' => ['example .com'];
        yield 'trailing newline' => ["example.com\n"];
        yield '64 characters label' => [str_repeat('a', 64).'.com'];
        yield '254 characters' => [self::longHost(254)];
    }

    #[DataProvider('refusedDomains')]
    public function testADomainIsAnAsciiHost(string $domain): void
    {
        $this->expectException(InvalidUserBlock::class);
        $this->expectExceptionMessageIsOrContains('A domain is a host in its ASCII form, 1 to 253 characters: labels of letters, digits or "-", as phil/url gives it, never an address.');

        Identifier::domain($domain);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
        yield '192 bytes' => [str_repeat('m', 192)];
        yield 'email address' => ['ada@example.org'];
        yield 'control character' => ["member\n"];
        yield 'not UTF-8' => ["\xFF"];
    }

    #[DataProvider('refusedMembers')]
    public function testAMemberIsAPrintableIdentifier(string $member): void
    {
        $this->expectException(InvalidUserBlock::class);
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.');

        Identifier::member($member);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedGroups(): iterable
    {
        yield 'empty' => [''];
        yield 'leading dash' => ['-forum'];
        yield 'leading slash' => ['/forum'];
        yield 'space' => ['my forum'];
        yield 'trailing newline' => ["forum\n"];
        yield '192 characters' => [str_repeat('g', 192)];
    }

    #[DataProvider('refusedGroups')]
    public function testAGroupIsAPlainName(string $group): void
    {
        $this->expectException(InvalidUserBlock::class);
        $this->expectExceptionMessageIsOrContains('A group is 1 to 191 letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.');

        Identifier::group($group);
    }

    public function testTheUnknownFilterMessageNamesIt(): void
    {
        self::assertSame('The member has no keyword filter "01ABC".', InvalidUserBlock::unknownFilter('01ABC')->getMessage());
    }

    /**
     * A host of exactly that length, in labels of 63 characters.
     */
    private static function longHost(int $length): string
    {
        $labels = [];

        while ($length > 0) {
            $size = min(63, $length);
            $labels[] = str_repeat('a', $size);
            $length -= $size + 1;
        }

        return implode('.', $labels);
    }
}
