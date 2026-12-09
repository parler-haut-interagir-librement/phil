<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Carrier;

use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * A box of the packing station and the weight it carries at most. A box whose limit nobody entered is not a box
 * without limit: its fit stays unknown, and the packer is told so rather than reassured.
 */
final readonly class Box
{
    private function __construct(
        public string $name,
        public ?int $maximumGrams,
    ) {
    }

    /**
     * @param int|null $maximumGrams the most it carries, contents and box together; null when nobody entered it
     */
    public static function of(string $name, ?int $maximumGrams = null): self
    {
        if ('' === trim($name) || mb_strlen($name) > 64) {
            throw InvalidValue::because('A box is named in 1 to 64 characters.');
        }

        if (null !== $maximumGrams && ($maximumGrams < 1 || $maximumGrams > 1_000_000)) {
            throw InvalidValue::because(\sprintf('A box carries 1 to 1000000 grams at most; %d is refused.', $maximumGrams));
        }

        return new self($name, $maximumGrams);
    }

    /**
     * Whether the parcel stays within the box's limit: exactly the limit fits, a gram more does not.
     */
    public function fit(Parcel $parcel): BoxFit
    {
        return match (true) {
            null === $this->maximumGrams => BoxFit::Unknown,
            $parcel->grams > $this->maximumGrams => BoxFit::Overweight,
            default => BoxFit::Within,
        };
    }
}
