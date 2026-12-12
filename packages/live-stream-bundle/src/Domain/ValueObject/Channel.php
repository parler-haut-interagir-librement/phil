<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\ValueObject;

use Phil\LiveStreamBundle\Domain\Exception\InvalidLiveStream;
use Phil\LiveStreamBundle\Domain\Platform;
use Phil\Url\Url;

/**
 * Where a stream is watched: an Owncast server, a YouTube live video, a Twitch channel or an HLS playlist, and the
 * addresses that follow from it. Every address is HTTPS.
 */
final readonly class Channel
{
    private function __construct(
        public Platform $platform,
        public string $identifier,
    ) {
    }

    /**
     * An Owncast server by its address, the root of its web interface, which may sit under a path.
     */
    public static function owncast(Url $server): self
    {
        if (null !== $server->query || null !== $server->fragment) {
            throw InvalidLiveStream::because('The address of an Owncast server has no query and no fragment: its endpoints are paths under it.');
        }

        return new self(Platform::Owncast, rtrim(self::secure($server)->toString(), '/'));
    }

    /**
     * A YouTube live by the identifier of its video, the 11 characters after `watch?v=`.
     */
    public static function youTube(string $videoId): self
    {
        if (1 !== preg_match('/^[A-Za-z0-9_-]{11}$/D', $videoId)) {
            throw InvalidLiveStream::because('A YouTube video identifier is 11 letters, digits, "-" or "_".');
        }

        return new self(Platform::YouTube, $videoId);
    }

    /**
     * A Twitch channel by its login, 4 to 25 lowercase letters, digits or underscores.
     */
    public static function twitch(string $login): self
    {
        if (1 !== preg_match('/^[a-z0-9_]{4,25}$/D', $login)) {
            throw InvalidLiveStream::because('A Twitch login is 4 to 25 lowercase letters, digits or underscores.');
        }

        return new self(Platform::Twitch, $login);
    }

    /**
     * An HLS playlist the site serves, played by the browser's own player rather than embedded.
     */
    public static function hls(Url $playlist): self
    {
        return new self(Platform::Hls, self::secure($playlist)->toString());
    }

    /**
     * The platform's own page of the stream, for a plain link that works without JavaScript.
     */
    public function watchUrl(): string
    {
        return match ($this->platform) {
            Platform::Owncast, Platform::Hls => $this->identifier,
            Platform::YouTube => 'https://www.youtube.com/watch?v='.$this->identifier,
            Platform::Twitch => 'https://www.twitch.tv/'.$this->identifier,
        };
    }

    /**
     * The player to embed once the viewer asks for it; null for an HLS playlist, which needs no third-party player.
     *
     * @param string $parentHost the host of the page that embeds it, which Twitch requires
     */
    public function embedUrl(string $parentHost): ?string
    {
        return match ($this->platform) {
            Platform::Owncast => $this->identifier.'/embed/video',
            // The domain that writes no cookies until the video plays.
            Platform::YouTube => 'https://www.youtube-nocookie.com/embed/'.$this->identifier.'?autoplay=1',
            Platform::Twitch => 'https://player.twitch.tv/?channel='.$this->identifier.'&parent='.$this->host($parentHost).'&autoplay=true',
            Platform::Hls => null,
        };
    }

    /**
     * The Owncast endpoint that says whether the server is on the air; null for another platform.
     */
    public function statusUrl(): ?string
    {
        return Platform::Owncast === $this->platform ? $this->identifier.'/api/status' : null;
    }

    private static function secure(Url $url): Url
    {
        if ('https' !== $url->scheme) {
            throw InvalidLiveStream::because(\sprintf('A stream is served over HTTPS, not %s.', $url->scheme));
        }

        return $url;
    }

    private function host(string $host): string
    {
        if (1 !== preg_match('/^[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?$/D', $host)) {
            throw InvalidLiveStream::because('The parent host is a lowercase host name, such as "example.com".');
        }

        return $host;
    }
}
