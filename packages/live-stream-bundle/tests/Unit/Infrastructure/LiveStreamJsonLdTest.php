<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Model\LiveStream;
use Phil\LiveStreamBundle\Domain\ValueObject\Channel;
use Phil\LiveStreamBundle\Infrastructure\JsonLd\LiveStreamJsonLd;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LiveStreamJsonLd::class)]
final class LiveStreamJsonLdTest extends TestCase
{
    public function testAnAnnouncedStream(): void
    {
        self::assertSame(
            '{"@context":"https://schema.org","@type":"VideoObject","name":"Dune \u003C/script\u003E","description":"Dune \u003C/script\u003E","url":"https://example.com/live?a=1\u0026b=2","uploadDate":"2026-12-12T19:00:00-05:00","publication":{"@type":"BroadcastEvent","isLiveBroadcast":true,"startDate":"2026-12-12T19:00:00-05:00"}}',
            new LiveStreamJsonLd()->encode($this->stream(), Url::fromString('https://example.com/live?a=1&b=2')),
        );
    }

    public function testAnArchivedStreamWithItsPoster(): void
    {
        $stream = $this->stream(Url::fromString('https://example.com/poster.jpg'));
        $stream->recordStatus(true, new DateTimeImmutable('2026-12-12T19:02:00-05:00'));
        $stream->recordStatus(false, new DateTimeImmutable('2026-12-12T21:30:00-05:00'));

        $encoder = new LiveStreamJsonLd();

        $ended = $this->decoded($encoder->encode($stream, Url::fromString('https://example.com/live'), 'Écran géant'));
        self::assertSame('Écran géant', $ended['description']);
        self::assertSame('https://example.com/poster.jpg', $ended['thumbnailUrl']);
        self::assertSame(['@type' => 'BroadcastEvent', 'isLiveBroadcast' => true, 'startDate' => '2026-12-12T19:02:00-05:00', 'endDate' => '2026-12-12T21:30:00-05:00'], $ended['publication']);
        self::assertArrayNotHasKey('contentUrl', $ended);
        self::assertStringContainsString('"Écran géant"', $encoder->encode($stream, Url::fromString('https://example.com/live'), 'Écran géant'));

        $stream->publishReplay(Url::fromString('https://cdn.example.com/replay.m3u8'));

        self::assertSame('https://cdn.example.com/replay.m3u8', $this->decoded($encoder->encode($stream, Url::fromString('https://example.com/live')))['contentUrl']);
    }

    public function testAnInvalidDescriptionIsSubstituted(): void
    {
        self::assertSame("Caf\u{FFFD}", $this->decoded(new LiveStreamJsonLd()->encode($this->stream(), Url::fromString('https://example.com/'), "Caf\xE9"))['description']);
    }

    /**
     * @return array<string, mixed>
     */
    private function decoded(string $json): array
    {
        $decoded = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function stream(?Url $poster = null): LiveStream
    {
        return new LiveStream('s', 'Dune </script>', Channel::twitch('gnome'), new DateTimeImmutable('2026-12-12T19:00:00-05:00'), $poster);
    }
}
