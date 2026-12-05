<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

/**
 * What Rotator::advance() did to one secret: the steps it took, in order, the ring it left, and why it stopped when it
 * waits or was refused.
 */
final readonly class Advance
{
    /**
     * @param list<Step> $steps
     */
    public function __construct(
        public string $secret,
        public array $steps,
        public KeyRing $ring,
        public ?string $reason = null,
    ) {
    }

    public function took(Step $step): bool
    {
        return \in_array($step, $this->steps, true);
    }
}
