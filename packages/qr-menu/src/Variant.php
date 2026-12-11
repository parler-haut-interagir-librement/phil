<?php

declare(strict_types=1);

namespace Phil\QrMenu;

use Phil\Money\Money;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Internal\Rules;

/**
 * One way to order an item, at a price of its own: a size of a t-shirt, a glass or a bottle. Each variant sells out
 * on its own.
 */
final readonly class Variant
{
    public const int MAX_LABEL_LENGTH = 100;

    public string $id;

    public string $label;

    /**
     * @throws InvalidMenu when the id, the label or the price breaks a rule
     */
    public function __construct(
        string $id,
        string $label,
        public Money $price,
        public Availability $availability = Availability::Available,
    ) {
        $this->id = Rules::id($id, 'a variant');
        $this->label = Rules::text($label, \sprintf('the label of the variant "%s"', $id), self::MAX_LABEL_LENGTH);
        Rules::price($price, \sprintf('the variant "%s"', $id));
    }

    public function withAvailability(Availability $availability): self
    {
        return new self($this->id, $this->label, $this->price, $availability);
    }
}
