<?php

declare(strict_types=1);

namespace Phil\UxCss\Contrast;

use Phil\UxCss\Token\Scheme;
use Stringable;

/**
 * A pair of colours that breaks the contrast rule, or a property the rule needs and cannot resolve.
 */
final readonly class Violation implements Stringable
{
    public function __construct(
        public string $foreground,
        public string $background,
        public ?Scheme $scheme,
        public ?float $ratio,
        public float $minimum,
        public string $reason,
        public State $state = State::Rest,
    ) {
    }

    public function __toString(): string
    {
        $seen = array_filter([$this->scheme?->value, State::Rest === $this->state ? null : $this->state->value]);

        return \sprintf(
            '%s on %s%s: %s',
            $this->foreground,
            $this->background,
            [] === $seen ? '' : ' ('.implode(', ', $seen).')',
            $this->reason,
        );
    }
}
