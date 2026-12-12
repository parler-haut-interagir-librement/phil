<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit\Domain;

use Phil\LiveStreamBundle\Domain\Exception\InvalidLiveStream;
use Phil\LiveStreamBundle\Domain\Platform;
use Phil\LiveStreamBundle\Domain\ValueObject\Channel;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Channel::class)]
#[CoversClass(Platform::class)]
#[CoversClass(InvalidLiveStream::class)]
final class ChannelTest extends TestCase
{
    public function testAnOwncastServerUnderAPath(): void
    {
        $channel = Channel::owncast(Url::fromString('https://live.example.com/club/'));

        self::assertSame(Platform::Owncast, $channel->platform);
        self::assertSame('https://live.example.com/club', $channel->watchUrl());
        self::assertSame('https://live.example.com/club/embed/video', $channel->embedUrl('example.com'));
        self::assertSame('https://live.example.com/club/api/status', $channel->statusUrl());
        self::assertSame('Owncast', $channel->platform->label());
    }

    public function testAnOwncastServerAtItsRoot(): void
    {
        self::assertSame('https://live.example.com/api/status', Channel::owncast(Url::fromString('https://live.example.com'))->statusUrl());
    }

    #[DataProvider('ownCastAddressesWithMore')]
    public function testAnOwncastAddressHoldsOnlyAPath(string $address): void
    {
        $this->expectExceptionObject(InvalidLiveStream::because('The address of an Owncast server has no query and no fragment: its endpoints are paths under it.'));

        Channel::owncast(Url::fromString($address));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ownCastAddressesWithMore(): iterable
    {
        yield 'a query' => ['https://live.example.com/?room=1'];
        yield 'a fragment' => ['https://live.example.com/#chat'];
    }

    public function testAYouTubeLiveWritesNoCookieBeforeItPlays(): void
    {
        $channel = Channel::youTube('dQw4w9WgXcQ');

        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $channel->watchUrl());
        self::assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1', $channel->embedUrl('example.com'));
        self::assertNull($channel->statusUrl());
        self::assertSame('YouTube', $channel->platform->label());
    }

    #[DataProvider('badVideoIds')]
    public function testAYouTubeIdentifierIsElevenCharacters(string $id): void
    {
        $this->expectExceptionObject(InvalidLiveStream::because('A YouTube video identifier is 11 letters, digits, "-" or "_".'));

        Channel::youTube($id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badVideoIds(): iterable
    {
        yield 'ten' => ['dQw4w9WgXc'];
        yield 'twelve' => ['dQw4w9WgXcQQ'];
        yield 'a slash' => ['dQw4w9/gXcQ'];
        yield 'a newline after' => ["dQw4w9WgXcQ\n"];
    }

    public function testATwitchChannelNamesItsParent(): void
    {
        $channel = Channel::twitch('gnome_42');

        self::assertSame('https://www.twitch.tv/gnome_42', $channel->watchUrl());
        self::assertSame('https://player.twitch.tv/?channel=gnome_42&parent=events.example.com&autoplay=true', $channel->embedUrl('events.example.com'));
        self::assertSame('Twitch', $channel->platform->label());
    }

    #[DataProvider('badLogins')]
    public function testATwitchLogin(string $login): void
    {
        $this->expectExceptionObject(InvalidLiveStream::because('A Twitch login is 4 to 25 lowercase letters, digits or underscores.'));

        Channel::twitch($login);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badLogins(): iterable
    {
        yield 'three' => ['abc'];
        yield 'twenty-six' => [str_repeat('a', 26)];
        yield 'uppercase' => ['Gnome'];
        yield 'a newline after' => ["gnome\n"];
    }

    public function testTwentyFiveCharactersAreALogin(): void
    {
        self::assertSame(str_repeat('a', 25), Channel::twitch(str_repeat('a', 25))->identifier);
    }

    #[DataProvider('badHosts')]
    public function testTheParentIsAHostName(string $host): void
    {
        $this->expectExceptionObject(InvalidLiveStream::because('The parent host is a lowercase host name, such as "example.com".'));

        Channel::twitch('gnome')->embedUrl($host);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badHosts(): iterable
    {
        yield 'empty' => [''];
        yield 'a query' => ['example.com&x=1'];
        yield 'a dot first' => ['.example.com'];
        yield 'a dash last' => ['example-'];
        yield 'uppercase' => ['Example.com'];
        yield 'too long' => [str_repeat('a', 254)];
        yield 'a newline after' => ["example.com\n"];
    }

    public function testShortAndLongHosts(): void
    {
        self::assertStringEndsWith('&parent=a&autoplay=true', (string) Channel::twitch('gnome')->embedUrl('a'));
        self::assertStringContainsString(str_repeat('a', 253), (string) Channel::twitch('gnome')->embedUrl(str_repeat('a', 253)));
        self::assertStringContainsString('&parent=a-b.c&', (string) Channel::twitch('gnome')->embedUrl('a-b.c'));
    }

    public function testAnHlsPlaylistIsPlayedRatherThanEmbedded(): void
    {
        $channel = Channel::hls(Url::fromString('https://cdn.example.com/live/index.m3u8'));

        self::assertSame('https://cdn.example.com/live/index.m3u8', $channel->watchUrl());
        self::assertNull($channel->embedUrl('example.com'));
        self::assertNull($channel->statusUrl());
        self::assertSame('HLS', $channel->platform->label());
    }

    public function testEveryAddressIsHttps(): void
    {
        $this->expectExceptionObject(InvalidLiveStream::because('A stream is served over HTTPS, not http.'));

        Channel::hls(Url::fromString('http://cdn.example.com/live/index.m3u8'));
    }

    public function testAnOwncastServerIsHttpsToo(): void
    {
        $this->expectException(InvalidLiveStream::class);

        Channel::owncast(Url::fromString('http://live.example.com'));
    }
}
