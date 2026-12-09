<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Unit\Feed;

use DateTimeImmutable;
use Phil\FeedImport\Exception\InvalidLimits;
use Phil\FeedImport\Feed\Feed;
use Phil\FeedImport\Feed\FeedEntry;
use Phil\FeedImport\Feed\FeedFormat;
use Phil\FeedImport\Feed\Links;
use Phil\FeedImport\Feed\ReaderLimits;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Feed::class)]
#[CoversClass(FeedEntry::class)]
#[CoversClass(Links::class)]
#[CoversClass(ReaderLimits::class)]
#[CoversClass(InvalidLimits::class)]
final class ValuesTest extends TestCase
{
    public function testTheKeyIsTheIdentifierThenTheLinkThenADigest(): void
    {
        $link = Url::fromString('https://example.org/a');
        $date = new DateTimeImmutable('@1764000000');

        self::assertSame('id:x', new FeedEntry(0, id: 'x', link: $link)->key());
        self::assertSame('link:https://example.org/a', new FeedEntry(0, link: $link, title: 'T')->key());
        self::assertSame('text:'.hash('sha256', "T\n1764000000\nS\nC"), new FeedEntry(0, title: 'T', summary: 'S', content: 'C', published: $date)->key());
        self::assertSame('text:'.hash('sha256', "T\n\n\n"), new FeedEntry(0, title: 'T')->key());
    }

    public function testALongKeyIsItsDigest(): void
    {
        $fits = str_repeat('a', FeedEntry::MAX_KEY_BYTES - 3);
        $over = $fits.'a';

        self::assertSame('id:'.$fits, new FeedEntry(0, id: $fits)->key());
        self::assertSame('id#'.hash('sha256', $over), new FeedEntry(0, id: $over)->key());
    }

    public function testTheFingerprintFollowsWhatAReaderSees(): void
    {
        $entry = new FeedEntry(0, id: 'x', link: Url::fromString('https://example.org/a'), title: 'T', summary: 'S', content: 'C', updated: new DateTimeImmutable('@1764000000'));
        $same = new FeedEntry(3, id: 'x', link: Url::fromString('https://example.org/a'), title: 'T', summary: 'S', content: 'C', authors: ['other'], updated: new DateTimeImmutable('@1764000000'), categories: ['c']);

        self::assertSame(hash('sha256', "https://example.org/a\x1FT\x1FS\x1FC\x1F1764000000"), $entry->fingerprint());
        self::assertSame($entry->fingerprint(), $same->fingerprint());
        self::assertSame(hash('sha256', "\x1F\x1F\x1F\x1F"), new FeedEntry(0)->fingerprint());
    }

    public function testTheDateIsThePublicationThenTheUpdate(): void
    {
        $published = new DateTimeImmutable('@1');
        $updated = new DateTimeImmutable('@2');

        self::assertSame($published, new FeedEntry(0, published: $published, updated: $updated)->date());
        self::assertSame($updated, new FeedEntry(0, updated: $updated)->date());
        self::assertNull(new FeedEntry(0)->date());
    }

    public function testLinksResolve(): void
    {
        self::assertSame('https://example.org/b/c', Links::resolve(' c ', 'https://example.org/b/a'));
        self::assertSame('mailto:a@example.org', Links::resolve('mailto:a@example.org', null));
        self::assertNull(Links::resolve('c', null));
        self::assertNull(Links::resolve('', 'https://example.org/'));
        self::assertNull(Links::resolve('  ', 'https://example.org/'));
        self::assertNotNull(Links::resolve('https://example.org/'.str_repeat('a', Url::MAX_LENGTH - 20), null));
        self::assertNull(Links::resolve('https://example.org/'.str_repeat('a', Url::MAX_LENGTH), null));
        self::assertSame('https://example.org/x', Links::web('/x', 'https://example.org/b/a')?->toString());
        self::assertNull(Links::web('mailto:a@example.org', null));
        self::assertNull(Links::web(null, 'https://example.org/'));
        self::assertNull(Links::web('http://localhost/', null));
    }

    /**
     * @return iterable<string, array{int, int, int, string}>
     */
    public static function limits(): iterable
    {
        yield 'too few bytes' => [ReaderLimits::MIN_BYTES - 1, 200, 2048, 'The bytes of a feed must be between 1024 and 16777216, 1023 given.'];
        yield 'too many bytes' => [ReaderLimits::MAX_BYTES + 1, 200, 2048, 'The bytes of a feed must be between 1024 and 16777216, 16777217 given.'];
        yield 'no entry' => [2048, 0, 2048, 'The entries of a feed must be between 1 and 1000, 0 given.'];
        yield 'too many entries' => [2048, ReaderLimits::MAX_ENTRIES + 1, 2048, 'The entries of a feed must be between 1 and 1000, 1001 given.'];
        yield 'too few content bytes' => [2048, 1, ReaderLimits::MIN_BYTES - 1, 'The bytes of the HTML of an entry must be between 1024 and 2097152, 1023 given.'];
        yield 'too many content bytes' => [2048, 1, ReaderLimits::MAX_CONTENT_BYTES + 1, 'The bytes of the HTML of an entry must be between 1024 and 2097152, 2097153 given.'];
    }

    #[DataProvider('limits')]
    public function testLimitsAreBounded(int $bytes, int $entries, int $contentBytes, string $message): void
    {
        $this->expectException(InvalidLimits::class);
        $this->expectExceptionMessageIsOrContains($message);

        new ReaderLimits($bytes, $entries, $contentBytes);
    }

    public function testLimitsAcceptTheirBounds(): void
    {
        $low = new ReaderLimits(ReaderLimits::MIN_BYTES, 1, ReaderLimits::MIN_BYTES);
        $high = new ReaderLimits(ReaderLimits::MAX_BYTES, ReaderLimits::MAX_ENTRIES, ReaderLimits::MAX_CONTENT_BYTES);

        self::assertSame([1024, 1, 1024], [$low->bytes, $low->entries, $low->contentBytes]);
        self::assertSame([16_777_216, 1000, 2_097_152], [$high->bytes, $high->entries, $high->contentBytes]);
        self::assertSame([2_097_152, 200, 524_288], [new ReaderLimits()->bytes, new ReaderLimits()->entries, new ReaderLimits()->contentBytes]);
    }

    public function testAFeedIsWholeByDefault(): void
    {
        $feed = new Feed(FeedFormat::Atom);

        self::assertSame([null, null, null, [], null, [], [], false], [$feed->title, $feed->link, $feed->self, $feed->hubs, $feed->ttl, $feed->entries, $feed->rejected, $feed->truncated]);
    }
}
