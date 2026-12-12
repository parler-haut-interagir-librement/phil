<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain;

/**
 * Who serves the stream: a self-hosted Owncast server, YouTube, Twitch, or an HLS playlist the site serves itself.
 */
enum Platform: string
{
    case Owncast = 'owncast';
    case YouTube = 'youtube';
    case Twitch = 'twitch';
    case Hls = 'hls';

    public function label(): string
    {
        return match ($this) {
            self::Owncast => 'Owncast',
            self::YouTube => 'YouTube',
            self::Twitch => 'Twitch',
            self::Hls => 'HLS',
        };
    }
}
