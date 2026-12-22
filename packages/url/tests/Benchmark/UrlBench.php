<?php

declare(strict_types=1);

namespace Phil\Url\Tests\Benchmark;

use Generator;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;

/**
 * Every `url_display` and `url_type` filter parses its address again, and each messaging service parses a typed
 * handle as a link: an IDNA conversion and a few regular expressions per call, and a spoof check per display. The
 * addresses are those of an import: plain and international hosts, uppercase, default ports, dot segments, tracking.
 */
#[BeforeMethods('setUp')]
final class UrlBench
{
    private Url $url;

    public function __construct()
    {
        $this->url = Url::fromString('https://example.com/');
    }

    /**
     * @param array{text: string} $params
     */
    public function setUp(array $params): void
    {
        try {
            $this->url = Url::fromString($params['text']);
        } catch (UrlException) {
            // A refused address keeps the default one for the display subject.
        }
    }

    /**
     * @param array{text: string} $params
     */
    #[ParamProviders('addresses')]
    #[Revs(500)]
    public function benchFromString(array $params): void
    {
        try {
            Url::fromString($params['text']);
        } catch (UrlException) {
        }
    }

    #[ParamProviders('addresses')]
    #[Revs(500)]
    public function benchDisplay(): void
    {
        $this->url->display();
    }

    /**
     * An import of links typed by people: every one is normalised, then cleaned of its tracking parameters.
     *
     * @param array{text: string} $params
     */
    #[ParamProviders('addresses')]
    #[Revs(500)]
    public function benchImport(array $params): void
    {
        try {
            Url::fromString($params['text'])->withoutTracking();
        } catch (UrlException) {
        }
    }

    /**
     * @return Generator<string, array{text: string}>
     */
    public function addresses(): Generator
    {
        yield 'short' => ['text' => 'https://example.com'];
        yield 'typical' => ['text' => 'https://www.example.com/shop/products/blue-mug?colour=blue&size=large#reviews'];
        yield 'uppercase, default port' => ['text' => 'HTTPS://WWW.Example.COM:443/Shop/./Products/../Mugs'];
        yield 'tracked' => ['text' => 'https://example.com/news?id=42&utm_source=newsletter&utm_medium=email&fbclid=IwAR0abc'];
        yield 'international' => ['text' => 'https://bücher.example/catalogue/livres'];
        yield 'international, default port' => ['text' => 'http://Bücher.Example:80/catalogue'];
        yield 'long query' => ['text' => 'https://example.com/search?'.str_repeat('filter%5B%5D=value&', 100)];
        yield 'refused handle' => ['text' => 'https://ada_lovelace'];
    }
}
