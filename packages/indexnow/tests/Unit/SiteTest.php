<?php

declare(strict_types=1);

namespace Phil\Indexnow\Tests\Unit;

use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Indexnow\Key;
use Phil\Indexnow\Site;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Site::class)]
final class SiteTest extends TestCase
{
    public function testASiteIsAHostAndItsKey(): void
    {
        $key = new Key('abcdefgh');
        $site = new Site('ph-il.ca', $key);

        self::assertSame('ph-il.ca', $site->host);
        self::assertSame($key, $site->key);
    }

    public function testASubdomainAndTheLongestHostAreTaken(): void
    {
        self::assertSame('www.example.org', new Site('www.example.org', new Key('abcdefgh'))->host);

        $longest = str_repeat(str_repeat('a', 63).'.', 3).str_repeat('b', 61);
        self::assertSame(253, \strlen($longest));
        self::assertSame($longest, new Site($longest, new Key('abcdefgh'))->host);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedHosts(): iterable
    {
        yield 'uppercase' => ['Example.org'];
        yield 'a single name' => ['localhost'];
        yield 'a scheme' => ['https://example.org'];
        yield 'a port' => ['example.org:443'];
        yield 'a path' => ['example.org/'];
        yield 'a leading hyphen' => ['-example.org'];
        yield 'a trailing dot' => ['example.org.'];
        yield 'a line break' => ["example.org\n"];
        yield 'too long' => [str_repeat(str_repeat('a', 63).'.', 3).str_repeat('b', 62)];
        yield 'a label too long' => [str_repeat('a', 64).'.org'];
        yield 'empty' => [''];
    }

    #[DataProvider('refusedHosts')]
    public function testAHostThatIsNotALowercaseNameIsRefused(string $host): void
    {
        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('A site is a host name in lowercase, as "example.org"; "'.mb_substr($host, 0, 80).'" is not.');

        new Site($host, new Key('abcdefgh'));
    }

    public function testTheMessageCutsALongHostToEightyCharacters(): void
    {
        $this->expectExceptionMessageIsOrContains('"'.str_repeat('a', 80).'" is not.');

        new Site(str_repeat('a', 300), new Key('abcdefgh'));
    }

    public function testTheMessageCutsAHostToEightyCharactersNotBytes(): void
    {
        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('A site is a host name in lowercase, as "example.org"; "'.str_repeat('é', 50).'" is not.');

        new Site(str_repeat('é', 50), new Key('abcdefgh'));
    }

    public function testAKeyFileOnAnotherHostIsRefused(): void
    {
        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('The key file of example.org lives on that host, not on cdn.example.org.');

        new Site('example.org', new Key('abcdefgh', Url::fromString('https://cdn.example.org/abcdefgh.txt')));
    }

    public function testAKeyFileOnTheSameHostIsTaken(): void
    {
        $site = new Site('example.org', new Key('abcdefgh', Url::fromString('https://example.org/fr/abcdefgh.txt')));

        self::assertSame('/fr/abcdefgh.txt', $site->key->filePath());
    }
}
