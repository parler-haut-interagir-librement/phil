<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Domain;

use Phil\InboundMailBundle\Domain\Authentication\Authentication;
use Phil\InboundMailBundle\Domain\Authentication\MethodResult;
use Phil\InboundMailBundle\Domain\Authentication\PublicSuffixList;
use Phil\InboundMailBundle\Domain\Authentication\Verdict;
use Phil\InboundMailBundle\Domain\Exception\InvalidPublicSuffixList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PublicSuffixList::class)]
#[CoversClass(InvalidPublicSuffixList::class)]
#[CoversClass(MethodResult::class)]
#[CoversClass(Authentication::class)]
final class PublicSuffixListTest extends TestCase
{
    /**
     * The rules of the list's own tests (https://github.com/publicsuffix/list/blob/main/tests/test_psl.txt) these cases
     * come from, with its comments and its two sections.
     */
    private const string LIST = <<<'PSL'
        // ===BEGIN ICANN DOMAINS===
        com
        // a comment
        uk
        co.uk
        jp
        ac.jp
        *.kobe.jp
        !city.kobe.jp
        *.ck
        !www.ck
        рф
        公司.cn
        cn

        // ===BEGIN PRIVATE DOMAINS===
        github.io	trailing text
        // ===END PRIVATE DOMAINS===
        PSL;

    /**
     * @return iterable<string, array{string, string, ?string}>
     */
    public static function domains(): iterable
    {
        yield 'a plain rule' => ['example.com', 'com', 'example.com'];
        yield 'a subdomain' => ['a.b.example.com', 'com', 'example.com'];
        yield 'the suffix itself' => ['com', 'com', null];
        yield 'two labels of suffix' => ['www.example.co.uk', 'co.uk', 'example.co.uk'];
        yield 'a wildcard' => ['a.b.kobe.jp', 'b.kobe.jp', 'a.b.kobe.jp'];
        yield 'a wildcard alone' => ['b.kobe.jp', 'b.kobe.jp', null];
        yield 'an exception' => ['city.kobe.jp', 'kobe.jp', 'city.kobe.jp'];
        yield 'under an exception' => ['www.city.kobe.jp', 'kobe.jp', 'city.kobe.jp'];
        yield 'another exception' => ['www.ck', 'ck', 'www.ck'];
        yield 'a wildcard over a top level' => ['a.www2.ck', 'www2.ck', 'a.www2.ck'];
        yield 'no rule: the last label' => ['example.example', 'example', 'example.example'];
        yield 'a rule in Unicode, compared in ASCII' => ['shop.xn--p1ai', 'xn--p1ai', 'shop.xn--p1ai'];
        yield 'a Unicode rule of two labels' => ['shop.xn--55qx5d.cn', 'xn--55qx5d.cn', 'shop.xn--55qx5d.cn'];
        yield 'a private rule' => ['a.github.io', 'github.io', 'a.github.io'];
        yield 'uppercase and a final dot' => ['WWW.Example.CO.UK.', 'co.uk', 'example.co.uk'];
    }

    #[DataProvider('domains')]
    public function testTheSuffixAndTheOrganization(string $domain, string $suffix, ?string $organization): void
    {
        $list = PublicSuffixList::fromString(self::LIST);

        self::assertSame($suffix, $list->publicSuffix($domain));
        self::assertSame($organization, $list->organizationalDomain($domain));
    }

    public function testRulesThatAreNotNamesAreSkipped(): void
    {
        $list = PublicSuffixList::fromString("com\n*.*.bad\n!*.bad\nhttp://evil.com/x\nuser@host.com\nback\\slash.com\nexa[mple.com\nshop.caf\xE9\nco.com\n");

        self::assertSame('bad', $list->publicSuffix('a.b.bad'));
        self::assertSame('com', $list->publicSuffix('host.com'));
        self::assertSame('com', $list->publicSuffix('slash.com'));
        self::assertSame('caf', $list->publicSuffix('a.shop.caf'), 'a rule that is not UTF-8 is no rule');
        self::assertSame('co.com', $list->publicSuffix('a.co.com'), 'the rules after them are read');
    }

    public function testLinesEndedByACarriageReturn(): void
    {
        $list = PublicSuffixList::fromString("// a comment\r\nuk\r\nco.uk\r\n*.kobe.jp\r\n!city.kobe.jp\r\n");

        self::assertSame('example.co.uk', $list->organizationalDomain('www.example.co.uk'));
        self::assertSame('b.kobe.jp', $list->publicSuffix('a.b.kobe.jp'));
        self::assertSame('kobe.jp', $list->publicSuffix('city.kobe.jp'));
    }

    public function testAnExceptionWithoutAParentIsSkipped(): void
    {
        $list = PublicSuffixList::fromString("*.example\n!example\n!net\nnet\n");

        self::assertSame('net', $list->publicSuffix('net'), 'no empty suffix');
        self::assertNull($list->organizationalDomain('net'));
        self::assertSame('a.net', $list->organizationalDomain('a.net'));
    }

    public function testAListWithoutRulesIsRefused(): void
    {
        $this->expectExceptionObject(InvalidPublicSuffixList::because('The public suffix list holds no rule.'));

        PublicSuffixList::fromString("// only a comment\n\n!www.ck\n");
    }

    public function testTheFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'psl');
        self::assertIsString($path);

        try {
            file_put_contents($path, self::LIST);
            self::assertSame('example.co.uk', PublicSuffixList::fromFile($path)->organizationalDomain('www.example.co.uk'));

            file_put_contents($path, str_repeat('/', PublicSuffixList::MAX_BYTES - 4)."\ncom");
            self::assertSame('example.com', PublicSuffixList::fromFile($path)->organizationalDomain('example.com'), 'a list of the largest size');

            file_put_contents($path, str_repeat('/', PublicSuffixList::MAX_BYTES)."\ncom");

            try {
                PublicSuffixList::fromFile($path);
                self::fail('A list too large was read.');
            } catch (InvalidPublicSuffixList $invalidPublicSuffixList) {
                self::assertSame(\sprintf('The public suffix list "%s" is larger than %d bytes.', $path, PublicSuffixList::MAX_BYTES), $invalidPublicSuffixList->getMessage());
            }
        } finally {
            @unlink($path);
        }

        $this->expectExceptionObject(InvalidPublicSuffixList::because(\sprintf('The public suffix list "%s" cannot be read.', \dirname($path))));
        PublicSuffixList::fromFile(\dirname($path));
    }

    public function testAlignmentByTheOrganization(): void
    {
        $list = PublicSuffixList::fromString(self::LIST);

        self::assertTrue(new MethodResult('dkim', 'pass', 'mail.example.co.uk')->alignsWith('news.example.co.uk', $list), 'siblings of one organization');
        self::assertTrue(new MethodResult('dkim', 'pass', 'example.co.uk')->alignsWith('news.example.co.uk', $list));
        self::assertFalse(new MethodResult('dkim', 'pass', 'co.uk')->alignsWith('example.co.uk', $list), 'a public suffix aligns with nothing');
        self::assertFalse(new MethodResult('dkim', 'pass', 'co.uk')->alignsWith('co.uk', $list));
        self::assertFalse(new MethodResult('dkim', 'pass', 'b.github.io')->alignsWith('a.github.io', $list));
        self::assertFalse(new MethodResult('dkim', 'pass', 'other.co.uk')->alignsWith('example.co.uk', $list));
        self::assertFalse(new MethodResult('dkim', 'pass')->alignsWith('example.co.uk', $list));

        self::assertTrue(new MethodResult('dkim', 'pass', 'co.uk')->alignsWith('example.co.uk'), 'without the list, a parent aligns');
        self::assertFalse(new MethodResult('dkim', 'pass', 'mail.example.co.uk')->alignsWith('news.example.co.uk'));

        $authentication = new Authentication([new MethodResult('spf', 'pass', 'bounce.example.co.uk')]);
        self::assertSame(Verdict::Pass, $authentication->verdict('example.co.uk', $list));
        self::assertSame(Verdict::None, $authentication->verdict('example.co.uk'));
    }
}
