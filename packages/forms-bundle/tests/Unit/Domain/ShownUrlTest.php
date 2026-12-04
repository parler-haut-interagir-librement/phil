<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Domain;

use Phil\FormsBundle\Domain\ValueObject\ShownUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShownUrl::class)]
final class ShownUrlTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function urls(): iterable
    {
        yield 'an origin' => ['https://hooks.example.com', 'https://hooks.example.com'];
        yield 'the root' => ['https://hooks.example.com/', 'https://hooks.example.com/'];
        yield 'a port' => ['https://hooks.example.com:8443/', 'https://hooks.example.com:8443/'];
        yield 'a path with a secret' => ['https://hooks.example.com/services/T000/B000/s3cr3t', 'https://hooks.example.com/…'];
        yield 'a query' => ['https://hooks.example.com?key=k3y', 'https://hooks.example.com/…'];
        yield 'a fragment' => ['https://hooks.example.com#k3y', 'https://hooks.example.com/…'];
        yield 'user information' => ['https://ada:p@ss@hooks.example.com', 'https://hooks.example.com/…'];
        yield 'an empty user information' => ['https://@hooks.example.com', 'https://hooks.example.com'];
        yield 'a backslash' => ['https://hooks.example.com\\s3cr3t', 'https://hooks.example.com/…'];
        yield 'a scheme in capitals' => ['HTTPS://Hooks.example.com/x', 'HTTPS://Hooks.example.com/…'];
        yield 'a line break' => ["https://hooks.exa\r\nmple.com\x7F", 'https://hooks.example.com'];
        yield 'no URL' => ['hooks.example.com/s3cr3t', '…'];
        yield 'nothing' => ['', ''];
        yield 'a control character alone' => ["\x00", ''];
        yield 'a long host' => ['https://'.str_repeat('é', 120).'.example/x', 'https://'.str_repeat('é', 92)];
    }

    #[DataProvider('urls')]
    public function testAUrlIsShownByItsOrigin(string $url, string $shown): void
    {
        self::assertSame($shown, ShownUrl::of($url));
    }

    public function testAShownUrlIsOneHundredCharactersAtMost(): void
    {
        self::assertSame(100, ShownUrl::MAX_LENGTH);
        self::assertSame('https://'.str_repeat('a', 86).'.com/…', ShownUrl::of('https://'.str_repeat('a', 86).'.com/x'));
        self::assertSame('https://'.str_repeat('a', 87).'.com/', ShownUrl::of('https://'.str_repeat('a', 87).'.com/x'));
    }

    public function testTheUrlsOfATextAreShownByTheirOrigin(): void
    {
        self::assertSame(
            'Timeout for "https://hooks.example.com/…". Then https://cdn.example/… failed, as did <https://b.example/…> and \'https://c.example\'',
            ShownUrl::in("Timeout for \"https://u:p@hooks.example.com/x?key=k3y\".\nThen https://cdn.example/x#sig=s1g failed, as did <https://b.example/ada@example.com> and 'https://c.example'"),
        );
        self::assertSame('Host hooks.example.com is down', ShownUrl::in('Host hooks.example.com is down'));
        self::assertSame('a b c', ShownUrl::in("a\r\nb\x7Fc"));
    }
}
