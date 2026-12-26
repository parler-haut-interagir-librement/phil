<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Import;

use DateTimeImmutable;
use Phil\Audio\AudioFormat;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;

/**
 * An episode as another feed gives it.
 */
final readonly class RemoteItem
{
    /**
     * @param string           $guid        as written there, or the address of the audio when it has none
     * @param int|null         $bytes       null when the feed does not say it
     * @param int|null         $duration    in milliseconds; null when the feed does not say it
     * @param list<RemoteText> $transcripts
     */
    public function __construct(
        public string $guid,
        public EpisodeDetails $details,
        public DateTimeImmutable $publishedAt,
        public string $audio,
        public AudioFormat $format,
        public ?int $bytes = null,
        public ?int $duration = null,
        public array $transcripts = [],
        public ?RemoteText $chapters = null,
    ) {
    }
}
