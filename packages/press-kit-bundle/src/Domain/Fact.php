<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain;

use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;

/**
 * A line of the fact sheet: a label and its value — "Developer", "Release date", "Platforms", "Price", "Website".
 */
final readonly class Fact
{
    public const int LABEL_LENGTH = 80;

    public const int VALUE_LENGTH = 500;

    /** @var non-empty-string */
    public string $label;

    /** @var non-empty-string */
    public string $value;

    /**
     * @throws InvalidPressKit
     */
    public function __construct(string $label, string $value)
    {
        $this->label = Text::of($label, self::LABEL_LENGTH, 'label of a fact');
        $this->value = Text::of($value, self::VALUE_LENGTH, 'value of a fact');
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidPressKit
     */
    public static function fromArray(array $values): self
    {
        return new self(Values::string($values, 'label'), Values::string($values, 'value'));
    }

    /**
     * @return array{label: string, value: string}
     */
    public function toArray(): array
    {
        return ['label' => $this->label, 'value' => $this->value];
    }
}
