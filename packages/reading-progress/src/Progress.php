<?php

declare(strict_types=1);

namespace Phil\ReadingProgress;

use DateTimeImmutable;
use JsonException;
use Phil\ReadingProgress\Exception\InvalidPosition;
use Phil\ReadingProgress\Exception\InvalidProgress;
use stdClass;

/**
 * One reader's progress through one document: the last position, the furthest percent reached, the instant of the last
 * position and the instant of completion. It keeps no history of reading, minute by minute or block by block. The
 * application stores it beside the reader and the document, as the text `toString()` gives, and reads it back with
 * `fromString()`.
 *
 * The furthest percent never goes down when the reader goes back, and completion is kept once reached. A position
 * recorded at an instant older than the last one, as from a second device that synchronises late, still counts for the
 * furthest percent but does not replace the last position.
 */
final readonly class Progress
{
    /** The longest stored text read: a block identifier of 128 characters and a quote of escaped characters fit. */
    public const int MAX_STORED_LENGTH = 1_024;

    /** The latest instant stored, the last second of the year 9999. */
    private const int MAX_TIMESTAMP = 253_402_300_799;

    private const array STORED_KEYS = ['block', 'offset', 'quote', 'percent', 'updated', 'completed'];

    private function __construct(
        public ?Position $position = null,
        public int $furthestPercent = 0,
        public ?DateTimeImmutable $updatedAt = null,
        public ?DateTimeImmutable $completedAt = null,
    ) {
    }

    /**
     * The progress of a reader who has not opened the document.
     */
    public static function none(): self
    {
        return new self();
    }

    /**
     * Reads the text `toString()` gave.
     *
     * @throws InvalidProgress when the text is too long, is not the stored form, or holds a position, a percent or an
     *                         instant outside its bounds or that do not hold together: a damaged text never reads as
     *                         a progress not started, which would announce the start again
     */
    public static function fromString(string $stored): self
    {
        if (\strlen($stored) > self::MAX_STORED_LENGTH) {
            throw InvalidProgress::because(\sprintf('Stored progress is at most %d bytes long.', self::MAX_STORED_LENGTH));
        }

        try {
            $data = json_decode($stored, false, 2, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidProgress::because('Stored progress is not JSON.', $jsonException);
        }

        if (!$data instanceof stdClass || self::STORED_KEYS !== array_keys(get_object_vars($data))) {
            throw InvalidProgress::because('Stored progress is an object of "block", "offset", "quote", "percent", "updated" and "completed", in that order.');
        }

        if (!\is_int($data->offset) || !\is_string($data->quote) || !\is_int($data->percent) || $data->percent < 0 || $data->percent > 100) {
            throw InvalidProgress::because('Stored progress holds an offset, a quote or a percent from 0 to 100 of the wrong type.');
        }

        $updatedAt = self::instant($data->updated);
        $completedAt = self::instant($data->completed);

        if (null === $data->block) {
            if (0 !== $data->offset || '' !== $data->quote || 0 !== $data->percent || $updatedAt instanceof DateTimeImmutable || $completedAt instanceof DateTimeImmutable) {
                throw InvalidProgress::because('Stored progress without a position holds nothing else.');
            }

            return new self();
        }

        if (!\is_string($data->block) || !$updatedAt instanceof DateTimeImmutable || ($completedAt instanceof DateTimeImmutable && 0 === $data->percent)) {
            throw InvalidProgress::because('Stored progress with a position holds its block identifier and its instant, and a completion only past 0 %.');
        }

        try {
            $position = new Position($data->block, $data->offset, $data->quote);
        } catch (InvalidPosition $invalidPosition) {
            throw InvalidProgress::because('Stored progress holds a position outside its bounds.', $invalidPosition);
        }

        return new self($position, $data->percent, $updatedAt, $completedAt);
    }

    public function isStarted(): bool
    {
        return $this->position instanceof Position;
    }

    public function isCompleted(): bool
    {
        return $this->completedAt instanceof DateTimeImmutable;
    }

    /**
     * Records that the reader `$readerId` is at `$position` in `$document` at `$at`.
     *
     * @param int $completionPercent the furthest percent from which the document counts as read, from 1 to 100; below
     *                               100 for a page whose last blocks a reader seldom scrolls to, such as references
     *
     * @throws InvalidProgress when the reader identifier does not match `Document::ID_PATTERN`, or the completion
     *                         percent is outside 1 to 100
     * @throws InvalidPosition when the document holds no block of the position
     */
    public function record(Document $document, string $readerId, Position $position, DateTimeImmutable $at, int $completionPercent = 100): ProgressUpdate
    {
        if (1 !== preg_match(Document::ID_PATTERN, $readerId)) {
            throw InvalidProgress::because('A reader identifier is 1 to 128 letters, digits, "_", ".", ":" or "-".');
        }

        if ($completionPercent < 1 || $completionPercent > 100) {
            throw InvalidProgress::because('A completion percent is from 1 to 100.');
        }

        $furthestPercent = max($this->furthestPercent, $document->percentAt($position));
        $late = $this->updatedAt instanceof DateTimeImmutable && $at->getTimestamp() < $this->updatedAt->getTimestamp();
        $events = [];

        if (!$this->isStarted()) {
            $events[] = new ReadingStarted($document->id, $readerId, $at);
        }

        $completedAt = $this->completedAt;

        if (!$completedAt instanceof DateTimeImmutable && $furthestPercent >= $completionPercent) {
            $completedAt = $at;
            $events[] = new ReadingCompleted($document->id, $readerId, $at);
        }

        return new ProgressUpdate(
            new self($late ? $this->position : $position, $furthestPercent, $late ? $this->updatedAt : $at, $completedAt),
            $events,
        );
    }

    /**
     * Where the reader resumes in the document as it is now: the last position found again, or lost when the reader
     * has not started or the place is gone.
     */
    public function resume(Document $document): Location
    {
        return $this->position instanceof Position ? $document->locate($this->position) : new Location(null, Anchoring::Lost);
    }

    /**
     * The text to store: a JSON object of the last position's block, offset and quote, the furthest percent, then the
     * Unix times of the last position and of completion, or null. It keeps whole seconds.
     */
    public function toString(): string
    {
        return json_encode([
            'block' => $this->position?->blockId,
            'offset' => $this->position->offset ?? 0,
            'quote' => $this->position->quote ?? '',
            'percent' => $this->furthestPercent,
            'updated' => $this->updatedAt?->getTimestamp(),
            'completed' => $this->completedAt?->getTimestamp(),
        ], \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }

    private static function instant(mixed $timestamp): ?DateTimeImmutable
    {
        if (null === $timestamp) {
            return null;
        }

        if (!\is_int($timestamp) || $timestamp < 0 || $timestamp > self::MAX_TIMESTAMP) {
            throw InvalidProgress::because('Stored progress holds an instant that is not a Unix time from 1970 to 9999.');
        }

        return new DateTimeImmutable('@'.$timestamp);
    }
}
