<?php

declare(strict_types=1);

namespace Phil\Url\Tests\Unit;

use Phil\Url\Exception\InvalidUrl;
use Phil\Url\PublicSuffixList;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PublicSuffixList::class)]
#[CoversClass(InvalidUrl::class)]
final class PublicSuffixListTest extends TestCase
{
    /** A few rules of each form, as the list writes them. */
    private const string LIST = <<<'DAT'
        // ===BEGIN ICANN DOMAINS===

        // ca : https://en.wikipedia.org/wiki/.ca
        ca
        qc.ca
        com
        uk
        co.uk
        jp
        // a wildcard and its exceptions
        *.kawasaki.jp
        !city.kawasaki.jp
        *.ck
        !www.ck
        // an international rule, in its own letters
        公司.cn
        cn
        // international rules, the ASCII label first, and one already in its ASCII form
        web.公司
        xn--55qx5d.example
          org   and the rest of the line is ignored
        // ===END ICANN DOMAINS===
        // ===BEGIN PRIVATE DOMAINS===
        GitHub.IO
        // rules no host can match, read without failing
        *.
        a..b
        DAT;

    /**
     * @return iterable<string, array{string, string, ?string}>
     */
    public static function hosts(): iterable
    {
        yield 'a plain domain' => ['https://www.example.com/', 'com', 'example.com'];
        yield 'a second-level suffix' => ['https://shop.example.co.uk/', 'co.uk', 'example.co.uk'];
        yield 'a provincial suffix' => ['https://ville.montreal.qc.ca/', 'qc.ca', 'montreal.qc.ca'];
        yield 'a suffix itself' => ['https://co.uk/', 'co.uk', null];
        yield 'a wildcard' => ['https://www.example.kawasaki.jp/', 'example.kawasaki.jp', 'www.example.kawasaki.jp'];
        yield 'a wildcard alone' => ['https://example.kawasaki.jp/', 'example.kawasaki.jp', null];
        yield 'an exception' => ['https://www.city.kawasaki.jp/', 'kawasaki.jp', 'city.kawasaki.jp'];
        yield 'an exception of a top-level wildcard' => ['https://www.ck/', 'ck', 'www.ck'];
        yield 'under a top-level wildcard' => ['https://a.b.ck/', 'b.ck', 'a.b.ck'];
        yield 'a private suffix' => ['https://ada.github.io/', 'github.io', 'ada.github.io'];
        yield 'an unknown top-level domain' => ['https://a.b.example/', 'example', 'b.example'];
        yield 'an international rule' => ['https://食狮.公司.cn/', 'xn--55qx5d.cn', 'xn--85x722f.xn--55qx5d.cn'];
        yield 'an international rule after an ASCII label' => ['https://a.b.web.公司/', 'web.xn--55qx5d', 'b.web.xn--55qx5d'];
        yield 'a rule in its ASCII form' => ['https://a.b.公司.example/', 'xn--55qx5d.example', 'b.xn--55qx5d.example'];
        yield 'a rule after spaces' => ['https://www.example.org/', 'org', 'example.org'];
    }

    #[DataProvider('hosts')]
    public function testTheLongestRuleWins(string $address, string $suffix, ?string $domain): void
    {
        $list = PublicSuffixList::fromString(self::LIST);
        $url = Url::fromString($address);

        self::assertSame($suffix, $list->publicSuffix($url));
        self::assertSame($domain, $list->registrableDomain($url));
    }

    public function testTwoHostsOfOneOwnerAreOneSite(): void
    {
        $list = PublicSuffixList::fromString(self::LIST);

        self::assertTrue($list->sameSite(Url::fromString('https://shop.example.co.uk/'), Url::fromString('https://www.example.co.uk/a')));
        self::assertFalse($list->sameSite(Url::fromString('https://ada.github.io/'), Url::fromString('https://eve.github.io/')));
        self::assertFalse($list->sameSite(Url::fromString('https://co.uk/'), Url::fromString('https://co.uk/')));
        self::assertFalse($list->sameSite(Url::fromString('https://example.com/'), Url::fromString('https://example.co.uk/')));
    }

    public function testTheListIsReadFromAFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'psl');
        self::assertIsString($path);
        file_put_contents($path, "com\r\nco.uk\rorg\r\n");

        try {
            self::assertSame('example.co.uk', PublicSuffixList::fromFile($path)->registrableDomain(Url::fromString('https://a.example.co.uk/')));
            self::assertSame('org', PublicSuffixList::fromFile($path)->publicSuffix(Url::fromString('https://a.example.org/')));
        } finally {
            unlink($path);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function empty(): iterable
    {
        yield 'nothing' => [''];
        yield 'comments only' => ["// a comment\n\n   \n// another"];
        yield 'a missing file' => ['missing'];
        yield 'a directory' => ['directory'];
    }

    #[DataProvider('empty')]
    public function testAListWithoutRulesIsRefused(string $list): void
    {
        $this->expectException(InvalidUrl::class);
        $this->expectExceptionMessageIsOrContains('The public suffix list holds no rule.');

        match ($list) {
            'missing' => PublicSuffixList::fromFile(__DIR__.'/missing.dat'),
            'directory' => PublicSuffixList::fromFile(__DIR__),
            default => PublicSuffixList::fromString($list),
        };
    }

    public function testAFileThatCannotBeReadIsRefused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'psl');
        self::assertIsString($path);
        file_put_contents($path, "com\n");
        chmod($path, 0o000);

        try {
            $this->expectException(InvalidUrl::class);
            $this->expectExceptionMessageIsOrContains('The public suffix list holds no rule.');

            PublicSuffixList::fromFile($path);
        } finally {
            chmod($path, 0o600);
            unlink($path);
        }
    }

    public function testAListOfOneKindOfRuleIsAList(): void
    {
        self::assertSame('a.b.ck', PublicSuffixList::fromString('*.ck')->registrableDomain(Url::fromString('https://a.b.ck/')));
        self::assertSame('ck', PublicSuffixList::fromString('!www.ck')->publicSuffix(Url::fromString('https://www.ck/')));
    }
}
