<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Unit\Source;

use Phil\FeedImport\Exception\InvalidSource;
use Phil\FeedImport\Source\FeedSource;
use Phil\FeedImport\Source\Fetched;
use Phil\FeedImport\Source\FetchValidators;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FeedSource::class)]
#[CoversClass(InvalidSource::class)]
#[CoversClass(FetchValidators::class)]
#[CoversClass(Fetched::class)]
final class ValuesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function addresses(): iterable
    {
        yield 'a web address' => ['https://example.org/feed.xml', 'https://example.org/feed.xml'];
        yield 'spaces around' => ['  http://example.org/feed  ', 'http://example.org/feed'];
        yield 'feed:// with spaces around' => ['  feed://example.org/rss ', 'https://example.org/rss'];
        yield 'feed:// as HTTPS' => ['feed://example.org/rss', 'https://example.org/rss'];
        yield 'FEED:// in capitals' => ['FEED://example.org/rss', 'https://example.org/rss'];
        yield 'feed: wrapping HTTP' => ['feed:http://example.org/rss', 'http://example.org/rss'];
        yield 'feed: wrapping HTTPS' => ['Feed:https://example.org/rss', 'https://example.org/rss'];
    }

    #[DataProvider('addresses')]
    public function testASourceReadsItsAddress(string $address, string $expected): void
    {
        $source = FeedSource::of('news', $address);

        self::assertSame('news', $source->id);
        self::assertSame($expected, $source->url->toString());
    }

    public function testASourceTakesAUrl(): void
    {
        $url = Url::fromString('https://example.org/');

        self::assertSame($url, FeedSource::of('a', $url)->url);
        self::assertSame(str_repeat('a', 255), FeedSource::of(str_repeat('a', 255), $url)->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function identifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 256)];
        yield 'a line break' => ["a\nb"];
        yield 'a delete' => ["a\x7F"];
    }

    #[DataProvider('identifiers')]
    public function testAnIdentifierIsChecked(string $id): void
    {
        $this->expectException(InvalidSource::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A source identifier holds 1 to 255 bytes, none of them a control character; %d bytes given.', \strlen($id)));

        FeedSource::of($id, 'https://example.org/');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedAddresses(): iterable
    {
        yield 'a private feed of a host that is an IP' => ['https://10.0.0.1/feed?token=secret', '"https://10.0.0.1/…" is not a public web address.'];
        yield 'another scheme' => ['ftp://example.org/feed', '"ftp://example.org/…" is not a public web address.'];
        yield 'feed: wrapping another scheme' => ['feed:ftp://example.org/', '"feed:…" is not a public web address.'];
        yield 'words' => ['not an address', '"not an address" is not a public web address.'];
    }

    #[DataProvider('refusedAddresses')]
    public function testAnAddressIsChecked(string $address, string $message): void
    {
        try {
            FeedSource::of('a', $address);
            self::fail('The address is accepted.');
        } catch (InvalidSource $invalidSource) {
            self::assertSame($message, $invalidSource->getMessage());
            self::assertNotNull($invalidSource->getPrevious());
        }
    }

    public function testValidatorsKeepOnlyWhatCanBeSentBack(): void
    {
        $validators = new FetchValidators(' "abc" ', 'Sat, 05 Dec 2026 10:00:00 GMT');

        self::assertSame('"abc"', $validators->etag);
        self::assertSame(['If-None-Match' => '"abc"', 'If-Modified-Since' => 'Sat, 05 Dec 2026 10:00:00 GMT'], $validators->headers());
        self::assertFalse($validators->isEmpty());
        self::assertFalse(new FetchValidators('a')->isEmpty());
        self::assertFalse(new FetchValidators(null, 'b')->isEmpty());
        self::assertSame(['If-Modified-Since' => 'b'], new FetchValidators(null, 'b')->headers());

        foreach (['', '  ', "a\nb", "a\x7F", str_repeat('a', FetchValidators::MAX_BYTES + 1)] as $refused) {
            self::assertTrue(new FetchValidators($refused, $refused)->isEmpty());
        }

        self::assertSame(str_repeat('a', FetchValidators::MAX_BYTES), new FetchValidators(str_repeat('a', FetchValidators::MAX_BYTES))->etag);
        self::assertSame([], new FetchValidators()->headers());
    }

    public function testFetchedTellsATextFromNoChange(): void
    {
        $url = Url::fromString('https://example.org/');
        $validators = new FetchValidators('a');
        $body = Fetched::body('<rss/>', $url, $validators);
        $none = Fetched::notModified($validators);

        self::assertFalse($body->isNotModified());
        self::assertSame(['<rss/>', $url, $validators], [$body->body, $body->url, $body->validators]);
        self::assertTrue($none->isNotModified());
        self::assertSame([null, null, $validators], [$none->body, $none->url, $none->validators]);
        self::assertTrue(Fetched::body('', $url)->validators->isEmpty());
    }
}
