<?php

declare(strict_types=1);

namespace Phil\Url\Tests\Benchmark;

use Generator;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\Enums\Collection\EnumSet;
use Phil\Url\KnownUrlType;
use Phil\Url\Url;
use Phil\Url\UrlTypes;

/**
 * The kind of an address, found for each link a form, an import or the filter `url_type` reads: the first kind of the
 * enum, the last ones, which every other kind refused before, and a Mastodon profile.
 */
#[BeforeMethods('setUp')]
final class UrlTypesBench
{
    private Url $url;

    /** @var EnumSet<KnownUrlType> */
    private readonly EnumSet $kinds;

    public function __construct()
    {
        $this->url = Url::fromString('https://example.com/');
        $this->kinds = EnumSet::all(KnownUrlType::class);
    }

    /**
     * @param array{text: string} $params
     */
    public function setUp(array $params): void
    {
        $this->url = Url::fromString($params['text']);
    }

    #[ParamProviders('addresses')]
    #[Revs(500)]
    public function benchDetect(): void
    {
        UrlTypes::detect($this->url, $this->kinds);
    }

    /**
     * @return Generator<string, array{text: string}>
     */
    public function addresses(): Generator
    {
        yield 'first kind' => ['text' => 'https://www.facebook.com/example'];
        yield 'middle kind' => ['text' => 'https://github.com/example'];
        yield 'website' => ['text' => 'https://www.example.com/shop/items'];
        yield 'mastodon profile' => ['text' => 'https://social.example/@ada'];
        yield 'profile elsewhere' => ['text' => 'https://medium.com/@ada'];
    }
}
