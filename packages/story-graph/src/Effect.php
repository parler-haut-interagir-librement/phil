<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

use Phil\StoryGraph\Exception\InvalidStory;

/**
 * A change to one variable of the reading, applied when a choice is taken or a node is entered: set a value, or add
 * to an integer. A story checks that every effect names a variable it declares, with a value of its kind.
 */
final readonly class Effect
{
    public function __construct(
        public EffectKind $kind,
        public string $variable,
        public bool|int|string $value,
    ) {
        if (!Names::isSymbol($variable)) {
            throw InvalidStory::because(\sprintf('"%s" is not a variable name', $variable));
        }

        if (!Names::isValue($value)) {
            throw InvalidStory::because(\sprintf('the value given to "%s" is out of bounds', $variable));
        }

        if (EffectKind::Add === $kind && !\is_int($value)) {
            throw InvalidStory::because(\sprintf('the effect adding to "%s" adds a %s, not an integer', $variable, Names::kindOf($value)));
        }
    }

    public static function set(string $variable, bool|int|string $value): self
    {
        return new self(EffectKind::Set, $variable, $value);
    }

    public static function add(string $variable, int $value): self
    {
        return new self(EffectKind::Add, $variable, $value);
    }

    /**
     * The value of the variable after the effect.
     */
    public function applyTo(bool|int|string $current): bool|int|string
    {
        if (EffectKind::Set === $this->kind) {
            return $this->value;
        }

        \assert(\is_int($current) && \is_int($this->value));

        // Both values lie within the bound, so their sum never overflows a 64-bit integer.
        return max(-Names::INTEGER_BOUND, min(Names::INTEGER_BOUND, $current + $this->value));
    }
}
