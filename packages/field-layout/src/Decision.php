<?php

declare(strict_types=1);

namespace Phil\FieldLayout;

/**
 * What the server decided for one submission: the state of every placement, the handles to validate and the values to
 * write.
 */
final readonly class Decision
{
    /**
     * @param array<string, PlacementState> $states the state of every placement, by handle, in reading order
     * @param array<string, mixed>          $values the values to validate and write, by handle, in reading order: nothing else of
     *                                              the submission is written
     */
    public function __construct(public array $states, public array $values)
    {
    }

    public function state(string $handle): ?PlacementState
    {
        return $this->states[$handle] ?? null;
    }

    public function isVisible(string $handle): bool
    {
        $state = $this->state($handle);

        return $state instanceof PlacementState && PlacementState::Hidden !== $state;
    }

    public function isEditable(string $handle): bool
    {
        return PlacementState::Editable === $this->state($handle);
    }

    /**
     * The handles to validate, in reading order: those written, which are the only ones validated.
     *
     * @return list<string>
     */
    public function validated(): array
    {
        return array_keys($this->values);
    }

    /**
     * @return list<string>
     */
    public function hidden(): array
    {
        return $this->having(PlacementState::Hidden);
    }

    /**
     * @return list<string>
     */
    public function readOnly(): array
    {
        return $this->having(PlacementState::ReadOnly);
    }

    /**
     * @return list<string>
     */
    private function having(PlacementState $state): array
    {
        return array_keys(array_filter($this->states, static fn (PlacementState $placement): bool => $placement === $state));
    }
}
