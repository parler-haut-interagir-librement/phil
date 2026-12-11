<?php

declare(strict_types=1);

namespace Phil\Assessment\Attempt;

use Phil\Assessment\Score\Decimal;

/**
 * A question of an attempt: the version it showed, the version of its stimulus, its points, the answers recorded — one
 * in deferred mode, one per try in interactive mode — and the mark given by hand.
 */
final readonly class AttemptItem
{
    /**
     * @param list<ItemTry> $tries
     */
    public function __construct(
        public string $question,
        public int $version,
        public Decimal $points,
        public ?string $stimulus = null,
        public ?int $stimulusVersion = null,
        public array $tries = [],
        public ?ManualMark $manual = null,
    ) {
    }

    public function lastTry(): ?ItemTry
    {
        return [] === $this->tries ? null : $this->tries[\count($this->tries) - 1];
    }

    public function withTry(ItemTry $try): self
    {
        return new self($this->question, $this->version, $this->points, $this->stimulus, $this->stimulusVersion, [...$this->tries, $try], $this->manual);
    }

    public function withOnlyTry(ItemTry $try): self
    {
        return new self($this->question, $this->version, $this->points, $this->stimulus, $this->stimulusVersion, [$try], $this->manual);
    }

    public function withManual(ManualMark $manual): self
    {
        return new self($this->question, $this->version, $this->points, $this->stimulus, $this->stimulusVersion, $this->tries, $manual);
    }
}
