<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain;

use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;

/**
 * A logo of the kit: a medium of phil/media-bundle, an SVG or a PNG, the background it is drawn for, and an optional
 * label that tells it from another of the same variant, such as `SVG` or `PNG, 2000 px`.
 */
final readonly class Logo
{
    public const int LABEL_LENGTH = 80;

    /** @var non-empty-string */
    public string $medium;

    public ?string $label;

    /**
     * @throws InvalidPressKit
     */
    public function __construct(string $medium, public LogoVariant $variant, ?string $label = null)
    {
        $this->medium = Text::medium($medium, 'a logo');
        $this->label = Text::optional($label, self::LABEL_LENGTH, 'label of a logo');
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidPressKit
     */
    public static function fromArray(array $values): self
    {
        $variant = LogoVariant::tryFrom(Values::string($values, 'variant')) ?? throw InvalidPressKit::because('The variant of a logo is light, dark, monochrome or icon.');

        return new self(Values::string($values, 'medium'), $variant, Values::optional($values, 'label'));
    }

    /**
     * @return array{medium: string, variant: string, label: ?string}
     */
    public function toArray(): array
    {
        return ['medium' => $this->medium, 'variant' => $this->variant->value, 'label' => $this->label];
    }
}
