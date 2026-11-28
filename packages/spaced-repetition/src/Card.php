<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition;

use DateTimeImmutable;
use Phil\SpacedRepetition\Exception\InvalidInput;

/**
 * A card's schedule: its state, when it falls due, its memory model, its last review, its step and its counts.
 *
 * Immutable: a review gives a new card. What the card asks or teaches stays with the application, under the same
 * identifier.
 */
final readonly class Card
{
    public const int MAX_ID_BYTES = 255;

    public const int MAX_COUNT = 1_000_000_000;

    /**
     * @param string                 $id         the application's identifier, from 1 to 255 bytes
     * @param float|null             $stability  null for a new card, from 0.001 to 36,500 days otherwise
     * @param float|null             $difficulty null for a new card, from 1 to 10 otherwise
     * @param DateTimeImmutable|null $lastReview null for a new card
     * @param int|null               $step       the index of the current step while learning or relearning, null otherwise
     */
    public function __construct(
        public string $id,
        public CardState $state,
        public DateTimeImmutable $due,
        public ?float $stability = null,
        public ?float $difficulty = null,
        public ?DateTimeImmutable $lastReview = null,
        public ?int $step = null,
        public int $reps = 0,
        public int $lapses = 0,
    ) {
        self::checkId($id);

        if ($reps < 0 || $reps > self::MAX_COUNT || $lapses < 0 || $lapses > $reps) {
            throw InvalidInput::because(\sprintf('The reviews of a card are from 0 to %d, and its lapses from 0 to its reviews.', self::MAX_COUNT));
        }

        $stepped = CardState::Learning === $state || CardState::Relearning === $state;

        if ($stepped !== (null !== $step) || (null !== $step && ($step < 0 || $step >= Parameters::MAX_STEPS))) {
            throw InvalidInput::because(\sprintf('A learning or relearning card has a step from 0 to %d; another card has none.', Parameters::MAX_STEPS - 1));
        }

        if (CardState::New === $state) {
            if (null !== $stability || null !== $difficulty || $lastReview instanceof DateTimeImmutable) {
                throw InvalidInput::because('A new card has no stability, difficulty or last review.');
            }

            return;
        }

        if (null === $stability || (!($stability >= Fsrs::MIN_STABILITY) || !($stability <= Fsrs::MAX_STABILITY))) {
            throw InvalidInput::because(\sprintf('A reviewed card has a stability from %s to %s days.', Fsrs::MIN_STABILITY, Fsrs::MAX_STABILITY));
        }

        if (null === $difficulty || (!($difficulty >= Fsrs::MIN_DIFFICULTY) || !($difficulty <= Fsrs::MAX_DIFFICULTY))) {
            throw InvalidInput::because('A reviewed card has a difficulty from 1 to 10.');
        }

        if (!$lastReview instanceof DateTimeImmutable || $due < $lastReview) {
            throw InvalidInput::because('A reviewed card has a last review, not after it falls due.');
        }
    }

    /**
     * A card nobody has reviewed yet, due at once.
     */
    public static function new(string $id, DateTimeImmutable $now): self
    {
        return new self($id, CardState::New, $now);
    }

    public function isDue(DateTimeImmutable $now): bool
    {
        return $this->due <= $now;
    }

    /**
     * The memory model, null for a new card.
     */
    public function memory(): ?Memory
    {
        return null === $this->stability || null === $this->difficulty ? null : new Memory($this->stability, $this->difficulty);
    }

    public static function checkId(string $id): void
    {
        if ('' === $id || \strlen($id) > self::MAX_ID_BYTES) {
            throw InvalidInput::because(\sprintf('A card identifier is from 1 to %d bytes.', self::MAX_ID_BYTES));
        }
    }
}
