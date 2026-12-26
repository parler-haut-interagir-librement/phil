<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\View;

/**
 * A chapter as the page of an episode lists it.
 */
final readonly class ShownChapter
{
    /**
     * @param string $audioUrl the audio, from the start of the chapter
     */
    public function __construct(
        public string $title,
        public string $start,
        public string $isoStart,
        public string $audioUrl,
        public ?string $url,
    ) {
    }
}
