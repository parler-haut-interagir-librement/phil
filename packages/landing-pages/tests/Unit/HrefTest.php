<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Unit;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Href;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Href::class)]
#[CoversClass(InvalidLandingPage::class)]
final class HrefTest extends TestCase
{
    #[DataProvider('links')]
    public function testALinkGoesToThePageTheSiteOrASafeScheme(string $href): void
    {
        self::assertSame($href, Href::link($href, 'A link'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function links(): iterable
    {
        yield 'anchor' => ['#register'];
        yield 'path' => ['/festival?year=2027#top'];
        yield 'root' => ['/'];
        yield 'double slash past the first segment' => ['/archives//2026'];
        yield 'http' => ['http://example.com'];
        yield 'https' => ['HTTPS://example.com/register?a=b'];
        yield 'host then query' => ['https://example.com?a=b'];
        yield 'host then anchor' => ['https://example.com#top'];
        yield 'mailto' => ['mailto:info@example.com'];
        yield 'tel' => ['tel:5551234'];
        yield 'unicode path' => ['/événements'];
    }

    #[DataProvider('refusedLinks')]
    public function testALinkCannotRunCode(string $href, string $reason): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('A link '.$reason));

        Href::link($href, 'A link');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedLinks(): iterable
    {
        $scheme = 'is a path of the site or an address in http, https, mailto, tel.';
        $clean = 'holds no space or control character.';

        yield 'javascript' => ['javascript:alert(1)', $scheme];
        yield 'data' => ['data:text/html,<script>', $scheme];
        yield 'relative' => ['register', $scheme];
        yield 'scheme-relative' => ['//evil.example', $scheme];
        yield 'scheme-relative by a backslash' => ['/\evil.example', $scheme];
        yield 'empty' => ['', $clean];
        yield 'anchor alone' => ['#', $scheme];
        yield 'anchor with a space' => ['#a b', $clean];
        yield 'space' => ['/a b', $clean];
        yield 'tab' => ["java\tscript:alert(1)", $clean];
        yield 'delete' => ["/a\x7F", $clean];
        yield 'not UTF-8' => ["/caf\xE9", $clean];
        yield 'no host' => ['https:///path', 'names its host, without a user part.'];
        yield 'user part' => ['https://bank.example@evil.example', 'names its host, without a user part.'];
        yield 'scheme without slashes' => ['https:example.com', 'names its host, without a user part.'];
        yield 'host after a prefix' => ['xhttps://example.com', $scheme];
        yield 'scheme after a path' => ['register/mailto:info@example.com', $scheme];
        yield 'uppercase scheme without slashes' => ['HTTPS:example.com', 'names its host, without a user part.'];
    }

    #[DataProvider('images')]
    public function testAnImageComesFromTheSiteOrTheWeb(string $src): void
    {
        self::assertSame($src, Href::image($src, 'An image'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function images(): iterable
    {
        yield 'path' => ['/images/hall.jpg'];
        yield 'https' => ['https://cdn.example.com/hall.jpg'];
        yield 'http' => ['http://cdn.example.com/hall.jpg'];
    }

    #[DataProvider('refusedImages')]
    public function testAnImageIsNotAnAnchorOrAnotherScheme(string $src): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('An image is a path of the site or an address in http, https.'));

        Href::image($src, 'An image');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedImages(): iterable
    {
        yield 'anchor' => ['#hall'];
        yield 'mailto' => ['mailto:info@example.com'];
        yield 'data' => ['data:image/png;base64,AAAA'];
    }
}
