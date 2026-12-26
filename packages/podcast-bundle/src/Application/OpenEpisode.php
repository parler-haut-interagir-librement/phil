<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use Phil\PodcastBundle\Domain\Enum\Audience;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use SensitiveParameter;

/**
 * An episode the gate opened to who asks. The audio, the chapters and the transcripts are read with it, so that none of
 * them is ever served without the check.
 */
final readonly class OpenEpisode
{
    /**
     * @internal only {@see EpisodeGate} makes one
     */
    public function __construct(
        public Podcast $podcast,
        public Episode $episode,
        #[SensitiveParameter]
        public ?string $token = null,
    ) {
    }

    /**
     * Whether what is read of it goes to this listener only, and is kept by no shared cache.
     */
    public function isPrivate(): bool
    {
        return null !== $this->token || Audience::Everyone !== $this->episode->audience();
    }
}
