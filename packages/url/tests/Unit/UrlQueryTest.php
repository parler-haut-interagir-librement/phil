<?php

declare(strict_types=1);

namespace Phil\Url\Tests\Unit;

use Phil\Url\AddressReader;
use Phil\Url\Campaign;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\TrackingParameters;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Url::class)]
#[CoversClass(TrackingParameters::class)]
#[CoversClass(Campaign::class)]
#[CoversClass(InvalidUrl::class)]
#[CoversClass(AddressReader::class)]
final class UrlQueryTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tracked(): iterable
    {
        yield 'campaign parameters' => ['https://example.com/news?id=42&utm_source=newsletter&utm_medium=email', 'https://example.com/news?id=42'];
        yield 'a click identifier first' => ['https://example.com/?fbclid=IwAR0&page=2', 'https://example.com/?page=2'];
        yield 'nothing left' => ['https://example.com/a?gclid=1&utm_campaign=x', 'https://example.com/a'];
        yield 'the fragment stays' => ['https://example.com/a?utm_source=x#reviews', 'https://example.com/a#reviews'];
        yield 'a name in uppercase' => ['https://example.com/a?UTM_Source=x&b=1', 'https://example.com/a?b=1'];
        yield 'an escaped name' => ['https://example.com/a?utm%5Fsource=x&b=1', 'https://example.com/a?b=1'];
        yield 'a name without value' => ['https://example.com/a?mc_eid&b=1', 'https://example.com/a?b=1'];
        yield 'empty parameters around' => ['https://example.com/a?&b=1&&utm_term=x&', 'https://example.com/a?b=1'];
        yield 'a value that looks like one' => ['https://example.com/a?q=utm_source', 'https://example.com/a?q=utm_source'];
        yield 'a name that only begins like one' => ['https://example.com/a?fbclidx=1', 'https://example.com/a?fbclidx=1'];
        yield 'an empty name with a value' => ['https://example.com/a?=1&utm_id=2', 'https://example.com/a?=1'];
    }

    #[DataProvider('tracked')]
    public function testTrackingParametersAreRemoved(string $text, string $clean): void
    {
        self::assertSame($clean, Url::fromString($text)->withoutTracking()->toString());
    }

    public function testAnAddressWithoutTrackingIsKeptAsWritten(): void
    {
        $url = Url::fromString('https://example.com/a?b=1&&c=2');

        self::assertSame($url, $url->withoutTracking());
        self::assertSame('b=1&&c=2', $url->query);
    }

    public function testAnAddressWithoutQueryIsKeptAndOurListIsBuiltOnce(): void
    {
        $url = Url::fromString('https://example.com/a#utm_source=x');

        self::assertSame($url, $url->withoutTracking());
        self::assertSame(TrackingParameters::shared(), TrackingParameters::shared());
        self::assertTrue(TrackingParameters::shared()->tracks('gclid'));
    }

    public function testAnApplicationAddsItsOwnNames(): void
    {
        $url = Url::fromString('https://example.com/a?ref=home&b=1&fbclid=2');

        self::assertSame('https://example.com/a?b=1', $url->withoutTracking(TrackingParameters::with('Ref'))->toString());
        self::assertSame('https://example.com/a?c=3', Url::fromString('https://example.com/a?ref=1&gclid=2&src=x&c=3')->withoutTracking(TrackingParameters::with('ref', 'src'))->toString());
        self::assertSame('https://example.com/a?ref=home&b=1&fbclid=2', $url->withoutTracking(new TrackingParameters(['session'], []))->toString());
        self::assertSame('https://example.com/a?b=1&fbclid=2', $url->withoutTracking(new TrackingParameters([], ['', 'RE']))->toString());
        self::assertFalse(new TrackingParameters([], [''])->tracks('anything'));
    }

    /**
     * Empty delimiters: a `?` or a `#` alone, `&` with nothing between, an `=` without a name, empty path segments.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function emptyDelimiters(): iterable
    {
        yield 'a question mark alone' => ['https://example.com/a?', 'https://example.com/a'];
        yield 'a hash alone' => ['https://example.com/a#', 'https://example.com/a'];
        yield 'both alone' => ['https://example.com/a?#', 'https://example.com/a'];
        yield 'an ampersand alone' => ['https://example.com/a?&', 'https://example.com/a?&'];
        yield 'an equals sign alone' => ['https://example.com/a?=', 'https://example.com/a?='];
        yield 'two ampersands' => ['https://example.com/a?b=1&&c=2', 'https://example.com/a?b=1&&c=2'];
        yield 'an empty value' => ['https://example.com/a?b=', 'https://example.com/a?b='];
        yield 'empty path segments' => ['https://example.com//a//', 'https://example.com//a//'];
        yield 'a hash in the query' => ['https://example.com/a?b=1#', 'https://example.com/a?b=1'];
    }

    #[DataProvider('emptyDelimiters')]
    public function testEmptyDelimitersAreKeptOrDroppedAsTheStandardSays(string $text, string $normalised): void
    {
        self::assertSame($normalised, Url::fromString($text)->toString());
    }

    public function testEmptyDelimitersGoWhenTheQueryIsRewritten(): void
    {
        self::assertSame(['b', 'a'], Url::fromString('https://example.com//b//a/')->segments());
        self::assertSame('https://example.com/a', Url::fromString('https://example.com/a?&')->withCampaign(new Campaign('x', 'y', 'z'))->withoutTracking()->toString());
        self::assertSame('https://example.com/a?=', Url::fromString('https://example.com/a?=&utm_id=1')->withoutTracking()->toString());
    }

    public function testACampaignTagsALink(): void
    {
        $url = Url::fromString('https://example.com/inscription?lang=fr&utm_source=old#form');

        self::assertSame(
            'https://example.com/inscription?lang=fr&utm_source=newsletter&utm_medium=email&utm_campaign=automne%202026&utm_term=adh%C3%A9sion&utm_content=bouton#form',
            $url->withCampaign(new Campaign(' Newsletter ', 'EMAIL', 'Automne 2026', 'Adhésion', 'bouton'))->toString(),
        );
        self::assertSame(
            'https://example.com/?utm_source=a&utm_medium=b&utm_campaign=c',
            Url::fromString('https://example.com/?utm_term=old&UTM_content=old')->withCampaign(new Campaign('a', 'b', 'c', ' ', ' '))->toString(),
        );
        self::assertSame('https://example.com/?fbclid=1&utm_source=a&utm_medium=b&utm_campaign=c', Url::fromString('https://example.com/?fbclid=1')->withCampaign(new Campaign('a', 'b', 'c'))->toString());
    }

    public function testACampaignKeepsItsValues(): void
    {
        $campaign = new Campaign('Mastodon', 'social', 'agm', 'vote', 'header');

        self::assertSame(['mastodon', 'social', 'agm', 'vote', 'header'], [$campaign->source, $campaign->medium, $campaign->name, $campaign->term, $campaign->content]);
        self::assertSame(['utm_source' => 'mastodon', 'utm_medium' => 'social', 'utm_campaign' => 'agm'], new Campaign('mastodon', 'social', 'agm')->parameters());
        self::assertNull(new Campaign('a', 'b', 'c')->term);
        self::assertNull(new Campaign('a', 'b', 'c')->content);
        self::assertSame(str_repeat('é', 100), new Campaign(str_repeat('É', 100), 'b', 'c')->source);
    }

    /**
     * @return iterable<string, array{string, string, string, ?string, ?string, string}>
     */
    public static function refusedCampaigns(): iterable
    {
        yield 'no source' => [' ', 'b', 'c', null, null, 'utm_source'];
        yield 'no medium' => ['a', '', 'c', null, null, 'utm_medium'];
        yield 'no name' => ['a', 'b', '', null, null, 'utm_campaign'];
        yield 'a source too long' => [str_repeat('a', 101), 'b', 'c', null, null, 'utm_source'];
        yield 'a control character' => ['a', "b\nc", 'c', null, null, 'utm_medium'];
        yield 'a term too long' => ['a', 'b', 'c', str_repeat('t', 101), null, 'utm_term'];
        yield 'a content with a delete character' => ['a', 'b', 'c', null, "x\x7F", 'utm_content'];
        yield 'a null byte' => ["a\x00b", 'b', 'c', null, null, 'utm_source'];
    }

    #[DataProvider('refusedCampaigns')]
    public function testACampaignIsRefusedWithoutItsValues(string $source, string $medium, string $name, ?string $term, ?string $content, string $parameter): void
    {
        $this->expectException(InvalidUrl::class);
        $this->expectExceptionMessageIsOrContains($parameter.' is a text of 1 to 100 characters, without control characters.');

        new Campaign($source, $medium, $name, $term, $content);
    }

    public function testATaggedAddressStaysWithinItsLength(): void
    {
        $url = Url::fromString('https://example.com/?q='.str_repeat('a', 1950));

        $this->expectException(InvalidUrl::class);
        $this->expectExceptionMessageIsOrContains('A web address is 2048 characters at most; this one is');

        $url->withCampaign(new Campaign(str_repeat('s', 100), 'b', 'c'));
    }

    public function testTheOriginIsSchemeHostAndPort(): void
    {
        self::assertSame('https://example.com', Url::fromString('https://Example.com:443/a?b#c')->origin());
        self::assertSame('http://example.com:8080', Url::fromString('http://example.com:8080/')->origin());
    }
}
