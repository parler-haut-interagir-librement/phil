<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\View;

use DateTimeImmutable;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;

/**
 * An episode as a page shows it.
 */
final readonly class ShownEpisode
{
    /**
     * @param string $duration    as people read it, `1:02:03`
     * @param string $isoDuration as the `datetime` of a `<time>` writes it, `PT3723S`
     * @param string $audioType   the media type of the audio
     */
    public function __construct(
        public string $id,
        public EpisodeDetails $details,
        public DateTimeImmutable $publishedAt,
        public string $duration,
        public string $isoDuration,
        public string $url,
        public string $audioUrl,
        public string $audioType,
    ) {
    }
}
