<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Infrastructure\JsonLd;

use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Model\LiveStream;
use Phil\LiveStreamBundle\Domain\StreamPhase;
use Phil\Url\Url;

/**
 * The schema.org `VideoObject` of a stream, its `BroadcastEvent` marked live, as search engines read a live stream
 * announced on its page; the recording becomes its `contentUrl` once published. Safe inside a script element.
 */
final readonly class LiveStreamJsonLd
{
    public function encode(LiveStream $stream, Url $page, string $description = ''): string
    {
        $broadcast = [
            '@type' => 'BroadcastEvent',
            'isLiveBroadcast' => true,
            'startDate' => ($stream->startedAt() ?? $stream->scheduledStart)->format(\DATE_RFC3339),
        ];

        if ($stream->endedAt() instanceof DateTimeImmutable) {
            $broadcast['endDate'] = $stream->endedAt()->format(\DATE_RFC3339);
        }

        $video = [
            '@context' => 'https://schema.org',
            '@type' => 'VideoObject',
            'name' => $stream->title,
            'description' => '' === $description ? $stream->title : $description,
            'url' => (string) $page,
            'uploadDate' => $stream->scheduledStart->format(\DATE_RFC3339),
            'publication' => $broadcast,
        ];

        if ($stream->poster instanceof Url) {
            $video['thumbnailUrl'] = (string) $stream->poster;
        }

        if (StreamPhase::Replay === $stream->phase()) {
            $video['contentUrl'] = (string) $stream->replay();
        }

        return json_encode($video, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
