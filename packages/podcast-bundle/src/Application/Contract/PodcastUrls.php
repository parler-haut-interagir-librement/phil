<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Contract;

use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\TimedText\TranscriptFormat;

/**
 * The absolute addresses of a podcast. With the token of a private feed, the address opens without signing in.
 */
interface PodcastUrls
{
    public function show(string $podcastSlug): string;

    public function feed(string $podcastSlug, ?string $token = null): string;

    public function episode(Podcast $podcast, Episode $episode): string;

    /**
     * The audio, in the extension of its format; the episode has one.
     */
    public function audio(Podcast $podcast, Episode $episode, ?string $token = null): string;

    public function chapters(Podcast $podcast, Episode $episode, ?string $token = null): string;

    public function transcript(Podcast $podcast, Episode $episode, string $language, TranscriptFormat $format, ?string $token = null): string;
}
