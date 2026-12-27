<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Application;

use Phil\LocaleBundle\Application\ReturnAddress;
use Phil\LocaleBundle\Application\SiteLocales;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(ReturnAddress::class)]
final class ReturnAddressTest extends TestCase
{
    #[DataProvider('kept')]
    public function testAPageOfTheSite(string $target, string $from = 'https://fr.example/locale/choose'): void
    {
        self::assertSame($target, $this->of($target, $from));
    }

    /**
     * @return iterable<string, array{0: string, 1?: string}>
     */
    public static function kept(): iterable
    {
        yield 'a path' => ['/fr/a?b=2#c'];
        yield 'the home page' => ['/'];
        yield 'the longest' => ['/'.str_repeat('a', 4095)];
        yield 'the host of the request' => ['https://fr.example/a'];
        yield 'the host of another language' => ['https://en.example/a?b=1'];
        yield 'the usual port, written' => ['https://en.example/a', 'https://fr.example:443/'];
        yield 'another port, the same' => ['http://en.example:8080/a', 'http://fr.example:8080/'];
        yield 'without encryption' => ['http://en.example/a', 'http://fr.example/'];
        yield 'a host of the request no language has' => ['https://www.example/a', 'https://www.example/'];
    }

    #[DataProvider('refused')]
    public function testAnythingElseIsTheHomePage(string $target, string $from = 'https://fr.example/locale/choose'): void
    {
        self::assertSame('/', $this->of($target, $from));
    }

    /**
     * @return iterable<string, array{0: string, 1?: string}>
     */
    public static function refused(): iterable
    {
        yield 'nothing' => [''];
        yield 'another host' => ['//elsewhere.example/a'];
        yield 'another host, for a browser' => ['/\elsewhere.example/a'];
        yield 'another site' => ['https://elsewhere.example/a'];
        yield 'a script' => ['javascript:alert(1)'];
        yield 'an identity' => ['https://ada:secret@fr.example/a'];
        yield 'a name' => ['https://ada@fr.example/a'];
        yield 'a password' => ['https://:secret@fr.example/a'];
        yield 'another port' => ['https://fr.example:8443/a'];
        yield 'less encryption' => ['http://fr.example/a'];
        yield 'the port of the other scheme' => ['http://fr.example:443/a'];
        yield 'a header' => ["/a\r\nSet-Cookie: a=b"];
        yield 'an end of line' => ["/a\n"];
        yield 'a null character' => ["/a\0"];
        yield 'a deleted character' => ["/a\x7F"];
        yield 'too long' => ['/'.str_repeat('a', 4096)];
        yield 'a word' => ['a'];
        yield 'no host' => ['data:text/plain,a'];
    }

    public function testTheHomePageOfAnApplicationInADirectory(): void
    {
        $request = Request::create('https://fr.example/app/index.php/locale/choose', server: ['SCRIPT_FILENAME' => '/srv/app/index.php', 'SCRIPT_NAME' => '/app/index.php']);

        self::assertSame('/app/index.php/', new ReturnAddress(new SiteLocales(['fr' => []]))->of('', $request));
    }

    private function of(string $target, string $from): string
    {
        return new ReturnAddress(new SiteLocales(['fr' => ['host' => 'fr.example'], 'en' => ['host' => 'en.example']]))->of($target, Request::create($from));
    }
}
