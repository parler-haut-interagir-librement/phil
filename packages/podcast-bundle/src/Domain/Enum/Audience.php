<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Enum;

/**
 * Who an episode is for. Its title, its notes, its chapters, its transcripts and its audio all follow it.
 */
enum Audience: string
{
    case Everyone = 'everyone';

    /** The people the application lets in, and the holders of a private feed. */
    case Subscribers = 'subscribers';
}
