<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\View;

/**
 * What one voice says in a row, a minute at most.
 */
final readonly class TranscriptPart
{
    /**
     * @param string|null $speaker null when the transcript does not say who speaks, whoever spoke before
     */
    public function __construct(
        public ?string $speaker,
        public string $start,
        public string $isoStart,
        public string $text,
    ) {
    }
}
