<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\ValueObject;

use Phil\Audio\AudioFormat;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Text;

/**
 * The audio of an episode: its format, its size and its duration, and where it is — a file the bundle keeps, by its
 * key, or an address elsewhere, never both.
 */
final readonly class AudioFile
{
    /** A week, in milliseconds. */
    public const int MAX_DURATION = 604_800_000;

    /**
     * @param int $bytes    the size of the file
     * @param int $duration in milliseconds
     */
    private function __construct(
        public AudioFormat $format,
        public int $bytes,
        public int $duration,
        public ?string $key,
        public ?string $url,
    ) {
        if (!self::isAccepted($format)) {
            throw InputRefused::because(Refusal::AudioType);
        }

        if ($bytes < 1) {
            throw InputRefused::because(Refusal::AudioSize);
        }

        if ($duration < 1 || $duration > self::MAX_DURATION) {
            throw InputRefused::because(Refusal::AudioDuration);
        }
    }

    /**
     * @throws InputRefused
     */
    public static function kept(string $key, AudioFormat $format, int $bytes, int $duration): self
    {
        return new self($format, $bytes, $duration, $key, null);
    }

    /**
     * @throws InputRefused
     */
    public static function elsewhere(string $url, AudioFormat $format, int $bytes, int $duration): self
    {
        return new self($format, $bytes, $duration, null, Text::address($url));
    }

    /**
     * MP3 and AAC in MPEG-4: what every podcast application plays.
     */
    public static function isAccepted(AudioFormat $format): bool
    {
        return AudioFormat::Mp3 === $format || AudioFormat::Aac === $format;
    }
}
