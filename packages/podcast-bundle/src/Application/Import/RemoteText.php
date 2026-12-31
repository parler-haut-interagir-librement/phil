<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Import;

/**
 * A transcript or the chapters of an episode of another feed: where they are, and what the feed says of them.
 */
final readonly class RemoteText
{
    /**
     * @param string|null $language of a transcript, as the feed writes it, valid or not; null when it says none
     * @param bool        $captions whether the feed says it is captions, `rel="captions"`
     */
    public function __construct(
        public string $address,
        public string $mediaType,
        public ?string $language = null,
        public bool $captions = false,
    ) {
    }
}
