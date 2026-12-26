<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use finfo;
use Phil\Audio\AudioFormat;
use Phil\Audio\Contract\MetadataReader;
use Phil\Audio\Exception\AudioException;
use Phil\PodcastBundle\Application\Contract\AudioStorage;
use Phil\PodcastBundle\Domain\Contract\EpisodeRepository;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\ValueObject\AudioFile;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Gives an episode its audio: a file the bundle keeps, whose type is read from its content, or the address of one kept
 * elsewhere.
 */
final readonly class EpisodeAudio
{
    /**
     * @param int $maxBytes the largest file kept
     */
    public function __construct(
        private EpisodeRepository $episodes,
        private AudioStorage $storage,
        private ClockInterface $clock,
        private ?MetadataReader $metadata,
        private int $maxBytes,
    ) {
    }

    /**
     * Keeps a copy of a local file, an upload for instance, in place of the audio the episode has.
     *
     * @param int|null $duration in milliseconds; read from the file when null, with the reader of `phil/audio`
     *
     * @throws InputRefused when the file is neither MP3 nor AAC in MPEG-4, is too large, or its duration is not known
     * @throws NotFound
     */
    public function keep(string $episode, string $path, ?int $duration = null): Episode
    {
        $current = $this->episodes->get($episode) ?? throw NotFound::of('episode');
        $bytes = is_file($path) ? filesize($path) : false;

        if (false === $bytes || $bytes < 1 || $bytes > $this->maxBytes) {
            throw InputRefused::because(Refusal::AudioSize, ['%max%' => intdiv($this->maxBytes, 1_048_576)]);
        }

        $format = $this->format($path);
        $audio = AudioFile::kept(
            \sprintf('%s/%s.%s', $current->id, Uuid::v4()->toRfc4122(), $format->extension()),
            $format,
            $bytes,
            $duration ?? $this->duration($path),
        );
        $this->storage->write((string) $audio->key, $path);

        try {
            return $this->record($current->id, $audio);
        } catch (Throwable $throwable) {
            $this->storage->delete((string) $audio->key);

            throw $throwable;
        }
    }

    /**
     * Links an audio file kept elsewhere, in place of the audio the episode has. Whoever has its address can hear it, so
     * the episode is for everyone.
     *
     * @param int $bytes    the size of the file, which the feed gives
     * @param int $duration in milliseconds
     *
     * @throws InputRefused
     * @throws NotFound
     */
    public function link(string $episode, string $url, AudioFormat $format, int $bytes, int $duration): Episode
    {
        return $this->record($episode, AudioFile::elsewhere($url, $format, $bytes, $duration));
    }

    private function record(string $id, AudioFile $audio): Episode
    {
        $now = $this->clock->now();
        $replaced = null;
        $episode = $this->episodes->change($id, static function (Episode $episode) use ($audio, $now, &$replaced): void {
            $replaced = $episode->audio()?->key;
            $episode->record($audio, $now);
        });

        if (\is_string($replaced)) {
            $this->storage->delete($replaced);
        }

        return $episode;
    }

    private function format(string $path): AudioFormat
    {
        $type = new finfo(\FILEINFO_MIME_TYPE)->file($path);
        // Many an .m4a carries a brand that says no more than MPEG-4.
        $format = AudioFormat::fromMediaType('video/mp4' === $type ? 'audio/mp4' : (string) $type);

        return $format instanceof AudioFormat && AudioFile::isAccepted($format) ? $format : throw InputRefused::because(Refusal::AudioType);
    }

    private function duration(string $path): int
    {
        try {
            return $this->metadata?->read($path)->duration ?? throw InputRefused::because(Refusal::AudioDuration);
        } catch (AudioException $audioException) {
            throw InputRefused::because(Refusal::AudioDuration, previous: $audioException);
        }
    }
}
