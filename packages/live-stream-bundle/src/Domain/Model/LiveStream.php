<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Model;

use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Event\StreamEnded;
use Phil\LiveStreamBundle\Domain\Event\StreamWentLive;
use Phil\LiveStreamBundle\Domain\Exception\InvalidLiveStream;
use Phil\LiveStreamBundle\Domain\StreamPhase;
use Phil\LiveStreamBundle\Domain\ValueObject\Channel;
use Phil\Url\Url;

/**
 * A stream announced for a time, then on the air, then over and archived. Its phase follows what its channel was seen
 * doing, never the clock: a stream that starts late stays announced until it is on the air.
 */
final class LiveStream
{
    public const int MAX_TITLE_LENGTH = 200;

    public readonly string $title;

    private ?DateTimeImmutable $startedAt = null;

    private ?DateTimeImmutable $endedAt = null;

    private ?Url $replay = null;

    public function __construct(
        public readonly string $id,
        string $title,
        public readonly Channel $channel,
        public readonly DateTimeImmutable $scheduledStart,
        public readonly ?Url $poster = null,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id)) {
            throw InvalidLiveStream::because('A stream identifier is 1 to 64 letters, digits, "-" or "_".');
        }

        $this->title = $this->title($title);
    }

    /**
     * Records whether the channel is on the air at an instant, and returns the event of the change, if any. Going back
     * on the air after an end resumes the stream: it keeps its start, and its end is forgotten.
     */
    public function recordStatus(bool $online, DateTimeImmutable $at): StreamWentLive|StreamEnded|null
    {
        if ($online && (!$this->startedAt instanceof DateTimeImmutable || $this->endedAt instanceof DateTimeImmutable)) {
            $resumed = $this->startedAt instanceof DateTimeImmutable;
            $this->startedAt ??= $at;
            $this->endedAt = null;
            $this->replay = null;

            return new StreamWentLive($this->id, $at, $resumed);
        }

        if (!$online && $this->startedAt instanceof DateTimeImmutable && !$this->endedAt instanceof DateTimeImmutable) {
            $this->endedAt = $at;

            return new StreamEnded($this->id, $at);
        }

        return null;
    }

    /**
     * Publishes the recording of a stream that is over.
     */
    public function publishReplay(Url $recording): void
    {
        if (!$this->endedAt instanceof DateTimeImmutable) {
            throw InvalidLiveStream::because('A replay is published once the stream has ended.');
        }

        $this->replay = $recording;
    }

    public function phase(): StreamPhase
    {
        return match (true) {
            !$this->startedAt instanceof DateTimeImmutable => StreamPhase::Upcoming,
            !$this->endedAt instanceof DateTimeImmutable => StreamPhase::Live,
            !$this->replay instanceof Url => StreamPhase::Ended,
            default => StreamPhase::Replay,
        };
    }

    public function startedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function endedAt(): ?DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function replay(): ?Url
    {
        return $this->replay;
    }

    private function title(string $title): string
    {
        // Invalid UTF-8 makes preg_replace() return null, refused as empty.
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $title));

        if ('' === $normalized || mb_strlen($normalized) > self::MAX_TITLE_LENGTH) {
            throw InvalidLiveStream::because(\sprintf('A stream title is 1 to %d characters of UTF-8.', self::MAX_TITLE_LENGTH));
        }

        return $normalized;
    }
}
