<?php

declare(strict_types=1);

namespace Phil\Milestones;

use Countable;
use DateTimeImmutable;
use JsonException;
use Phil\Milestones\Exception\InvalidUnlock;
use stdClass;

/**
 * The milestones of one goal unlocked so far, each with the instant it unlocked, and the instant the goal closed. The
 * application stores them beside the goal, as the text `toString()` gives, and reads them back with `fromString()`.
 *
 * An unlock is never undone by the counter going down, as after a refund: only `without()` withdraws one. The first
 * instant is kept when a milestone unlocks again or the goal closes again.
 */
final readonly class Unlocks implements Countable
{
    /** The longest stored text read: the unlocks of a goal of the most milestones, with room to spare. */
    public const int MAX_STORED_LENGTH = 32_768;

    /** The latest instant stored, the last second of the year 9999. */
    private const int MAX_TIMESTAMP = 253_402_300_799;

    /**
     * @param array<int|string, DateTimeImmutable> $unlockedAt the instant each milestone unlocked, by identifier, in
     *                                                         the order they unlocked; PHP turns an identifier of
     *                                                         digits into an integer key
     */
    private function __construct(
        private array $unlockedAt = [],
        private ?DateTimeImmutable $closedAt = null,
    ) {
    }

    public static function none(): self
    {
        return new self();
    }

    /**
     * Reads the text `toString()` gave.
     *
     * @throws InvalidUnlock when the text is too long, is not the stored form, or holds an identifier, an instant or a
     *                       number of unlocks outside its bounds: a damaged text never reads as fewer unlocks, which
     *                       would announce them again
     */
    public static function fromString(string $stored): self
    {
        if (\strlen($stored) > self::MAX_STORED_LENGTH) {
            throw InvalidUnlock::because(\sprintf('Stored unlocks are at most %d bytes long.', self::MAX_STORED_LENGTH));
        }

        try {
            $data = json_decode($stored, false, 3, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidUnlock::because('Stored unlocks are not JSON.', $jsonException);
        }

        if (!$data instanceof stdClass || ['unlocked', 'closed'] !== array_keys(get_object_vars($data)) || !$data->unlocked instanceof stdClass) {
            throw InvalidUnlock::because('Stored unlocks are an object of "unlocked", an object, then "closed".');
        }

        $unlocks = new self(closedAt: null === $data->closed ? null : self::instant($data->closed));

        foreach (get_object_vars($data->unlocked) as $id => $timestamp) {
            if (1 !== preg_match(Milestone::ID_PATTERN, (string) $id)) {
                throw InvalidUnlock::because('Stored unlocks hold an identifier that is not a milestone identifier.');
            }

            $unlocks = $unlocks->stored((string) $id, self::instant($timestamp));
        }

        return $unlocks;
    }

    /**
     * Whether the milestone `$id` is unlocked.
     */
    public function isUnlocked(string $id): bool
    {
        return isset($this->unlockedAt[$id]);
    }

    /**
     * The instant the milestone `$id` unlocked, or null while it is locked.
     */
    public function unlockedAt(string $id): ?DateTimeImmutable
    {
        return $this->unlockedAt[$id] ?? null;
    }

    /**
     * @return list<string> the identifiers of the unlocked milestones, in the order they unlocked
     */
    public function ids(): array
    {
        return array_map(strval(...), array_keys($this->unlockedAt));
    }

    public function isClosed(): bool
    {
        return $this->closedAt instanceof DateTimeImmutable;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    /**
     * The unlocks with the milestone `$id` unlocked at `$at`; a milestone already unlocked keeps its first instant.
     * `Goal::advance()` and `Goal::unlock()` call it after checking the milestone belongs to the goal.
     *
     * @throws InvalidUnlock when the goal is closed, or the identifier or the number of unlocks is outside its bounds
     */
    public function with(string $id, DateTimeImmutable $at): self
    {
        if ($this->closedAt instanceof DateTimeImmutable) {
            throw InvalidUnlock::because(\sprintf('The goal is closed: the milestone "%s" can no longer unlock.', $id));
        }

        if (1 !== preg_match(Milestone::ID_PATTERN, $id)) {
            throw InvalidUnlock::because('Only a milestone identifier unlocks.');
        }

        return $this->stored($id, $at);
    }

    /**
     * The unlocks without the milestone `$id`, as when an administrator withdraws an unlock made by mistake; closing
     * does not prevent it.
     */
    public function without(string $id): self
    {
        $unlockedAt = $this->unlockedAt;
        unset($unlockedAt[$id]);

        return new self($unlockedAt, $this->closedAt);
    }

    /**
     * The unlocks of the goal closed at `$at`: nothing unlocks any more, and the rewards that last until the close
     * end. A goal already closed keeps its first instant.
     */
    public function closed(DateTimeImmutable $at): self
    {
        return new self($this->unlockedAt, $this->closedAt ?? $at);
    }

    public function count(): int
    {
        return \count($this->unlockedAt);
    }

    /**
     * The text to store: a JSON object of the unlocked milestones, each with the Unix time it unlocked, in the order
     * they unlocked, then the Unix time the goal closed or null. It keeps whole seconds.
     */
    public function toString(): string
    {
        $unlocked = [];

        foreach ($this->unlockedAt as $id => $at) {
            $unlocked[$id] = $at->getTimestamp();
        }

        return json_encode(['unlocked' => $unlocked, 'closed' => $this->closedAt?->getTimestamp()], \JSON_FORCE_OBJECT | \JSON_THROW_ON_ERROR);
    }

    private function stored(string $id, DateTimeImmutable $at): self
    {
        if (isset($this->unlockedAt[$id])) {
            return $this;
        }

        if (\count($this->unlockedAt) >= Goal::MAX_MILESTONES) {
            throw InvalidUnlock::because(\sprintf('A goal holds at most %d unlocks.', Goal::MAX_MILESTONES));
        }

        $unlockedAt = $this->unlockedAt;
        $unlockedAt[$id] = $at;

        return new self($unlockedAt, $this->closedAt);
    }

    private static function instant(mixed $timestamp): DateTimeImmutable
    {
        if (!\is_int($timestamp) || $timestamp < 0 || $timestamp > self::MAX_TIMESTAMP) {
            throw InvalidUnlock::because('Stored unlocks hold an instant that is not a Unix time from 1970 to 9999.');
        }

        return new DateTimeImmutable('@'.$timestamp);
    }
}
