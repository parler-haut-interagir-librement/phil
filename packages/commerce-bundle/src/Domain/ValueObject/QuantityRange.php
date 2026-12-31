<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\ValueObject;

use Phil\Ddd\Exception\InvalidValue;

/**
 * The quantities a line may hold of a sellable: from a minimum, up to a maximum when there is one, in steps counted
 * from the minimum — a minimum of 4 and a step of 6 allow 4, 10, 16 and so on.
 */
final readonly class QuantityRange
{
    private function __construct(
        public int $minimum,
        public ?int $maximum,
        public int $step,
    ) {
    }

    /**
     * @param int|null $maximum no limit when null
     */
    public static function of(int $minimum = 1, ?int $maximum = null, int $step = 1): self
    {
        if ($minimum < 1 || $step < 1 || (null !== $maximum && $maximum < $minimum)) {
            throw InvalidValue::because('The quantities of a line start at one unit or more, in steps of one or more, up to a maximum no smaller.');
        }

        return new self($minimum, $maximum, $step);
    }

    public function allows(int $quantity): bool
    {
        return $quantity >= $this->minimum
            && $quantity <= ($this->maximum ?? $quantity)
            && 0 === ($quantity - $this->minimum) % $this->step;
    }
}
