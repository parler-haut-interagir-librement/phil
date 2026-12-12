<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Model\LiveStream;
use Phil\LiveStreamBundle\Domain\ValueObject\Channel;
use Phil\LiveStreamBundle\Infrastructure\Html\FacadeHtml;
use Phil\LiveStreamBundle\Infrastructure\Html\FacadeWording;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FacadeHtml::class)]
#[CoversClass(FacadeWording::class)]
final class FacadeHtmlTest extends TestCase
{
    public function testAnAnnouncedStreamSaysWhenItStarts(): void
    {
        $html = new FacadeHtml()->render($this->stream(Channel::twitch('gnome')), 'example.com');

        self::assertStringStartsWith('<div class="phil-live-stream" data-phase="upcoming"><p>Dune &lt;live&gt; starts <time datetime="2026-12-12T19:00:00-05:00">December 12, 2026', $html);
        self::assertStringContainsString('7:00', $html);
        self::assertStringEndsWith('</time></p></div>', $html);
    }

    public function testInFrench(): void
    {
        $html = new FacadeHtml()->render($this->stream(Channel::twitch('gnome')), 'example.com', FacadeWording::french());

        self::assertStringContainsString('<p>Dune &lt;live&gt; commence <time datetime="2026-12-12T19:00:00-05:00">12 décembre 2026', $html);
        self::assertStringContainsString('19:00</time>', $html);
    }

    /**
     * Nothing of the platform loads before the button: the player waits in an inert template.
     */
    public function testOnTheAirTheThirdPartyPlayerIsAFacade(): void
    {
        $stream = $this->stream(Channel::twitch('gnome'), Url::fromString('https://example.com/poster.jpg?a=1&b=2'));
        $stream->recordStatus(true, new DateTimeImmutable());

        self::assertSame(
            '<div class="phil-live-stream" data-phase="live"><div data-controller="phil--live-stream-bundle--facade">'
            .'<img src="https://example.com/poster.jpg?a=1&amp;b=2" alt="" loading="lazy">'
            .'<p><a href="https://www.twitch.tv/gnome">Watch on Twitch</a></p>'
            .'<button type="button" hidden data-phil--live-stream-bundle--facade-target="button" data-action="phil--live-stream-bundle--facade#load">Play “Dune &lt;live&gt;” here</button>'
            .'<template data-phil--live-stream-bundle--facade-target="player"><iframe src="https://player.twitch.tv/?channel=gnome&amp;parent=example.com&amp;autoplay=true" title="Dune &lt;live&gt;" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></template>'
            .'</div></div>',
            new FacadeHtml()->render($stream, 'example.com'),
        );
    }

    public function testWithoutPoster(): void
    {
        $stream = $this->stream(Channel::youTube('dQw4w9WgXcQ'));
        $stream->recordStatus(true, new DateTimeImmutable());

        $html = new FacadeHtml()->render($stream, 'example.com', FacadeWording::french());

        self::assertStringContainsString('<div data-controller="phil--live-stream-bundle--facade"><p><a href="https://www.youtube.com/watch?v=dQw4w9WgXcQ">Regarder sur YouTube</a></p>', $html);
        self::assertStringContainsString('>Lire « Dune &lt;live&gt; » ici</button>', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testAnHlsStreamIsALink(): void
    {
        $stream = $this->stream(Channel::hls(Url::fromString('https://cdn.example.com/live.m3u8')));
        $stream->recordStatus(true, new DateTimeImmutable());

        self::assertSame(
            '<div class="phil-live-stream" data-phase="live"><p><a href="https://cdn.example.com/live.m3u8">Watch on HLS</a></p></div>',
            new FacadeHtml()->render($stream, 'example.com'),
        );
    }

    public function testOverThenArchived(): void
    {
        $stream = $this->stream(Channel::twitch('gnome'));
        $stream->recordStatus(true, new DateTimeImmutable());
        $stream->recordStatus(false, new DateTimeImmutable());

        self::assertSame('<div class="phil-live-stream" data-phase="ended"><p>Dune &lt;live&gt; has ended; its replay is coming.</p></div>', new FacadeHtml()->render($stream, 'example.com'));

        $stream->publishReplay(Url::fromString('https://cdn.example.com/replay.m3u8?x=1&y=2'));

        self::assertSame('<div class="phil-live-stream" data-phase="replay"><p><a href="https://cdn.example.com/replay.m3u8?x=1&amp;y=2">Watch the replay of “Dune &lt;live&gt;”</a></p></div>', new FacadeHtml()->render($stream, 'example.com'));
    }

    public function testTheFrenchWords(): void
    {
        $stream = $this->stream(Channel::twitch('gnome'));
        $stream->recordStatus(true, new DateTimeImmutable());
        $stream->recordStatus(false, new DateTimeImmutable());

        self::assertStringContainsString('<p>Dune &lt;live&gt; est terminé ; sa rediffusion s’en vient.</p>', new FacadeHtml()->render($stream, 'example.com', FacadeWording::french()));

        $stream->publishReplay(Url::fromString('https://cdn.example.com/replay.m3u8'));

        self::assertStringContainsString('>Voir la rediffusion de « Dune &lt;live&gt; »</a>', new FacadeHtml()->render($stream, 'example.com', FacadeWording::french()));
    }

    public function testAnApostropheIsAnHtml5Reference(): void
    {
        $stream = new LiveStream('s', "Paul's ordeal", Channel::twitch('gnome'), new DateTimeImmutable());
        $stream->recordStatus(true, new DateTimeImmutable());

        self::assertStringContainsString('title="Paul&apos;s ordeal"', new FacadeHtml()->render($stream, 'example.com'));
    }

    public function testTheApplicationsOwnWords(): void
    {
        $wording = new FacadeWording('en', '"{title}" on {platform}', 'p', 'w', 'e', 'r');

        self::assertStringContainsString('<p>&quot;Dune &lt;live&gt;&quot; on Twitch <time', new FacadeHtml()->render($this->stream(Channel::twitch('gnome')), 'example.com', $wording));
        self::assertSame('en', $wording->locale);
    }

    private function stream(Channel $channel, ?Url $poster = null): LiveStream
    {
        return new LiveStream('s', 'Dune <live>', $channel, new DateTimeImmutable('2026-12-12T19:00:00-05:00'), $poster);
    }
}
