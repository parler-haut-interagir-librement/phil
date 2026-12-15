<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Internal\Text;

/**
 * The welcome of guide dogs and service dogs (CAN-ASC-5.2.1, clause 15): admitted everywhere, without documents or a
 * fee; where the law or safety keeps them out of a space, the alternative offered instead is published with it.
 */
final readonly class ServiceDogs
{
    public const int TEXT = 1000;

    private function __construct(
        public ?string $restriction,
        public ?string $alternative,
    ) {
    }

    public static function admitted(): self
    {
        return new self(null, null);
    }

    /**
     * @param string $restriction the space and the reason, such as "Kitchen workshop: food safety rules"
     * @param string $alternative the service given instead, at no cost
     *
     * @throws InvalidAccessibilityInfo when a text breaks its rule
     */
    public static function restricted(string $restriction, string $alternative): self
    {
        return new self(Text::block($restriction, 'restriction', self::TEXT), Text::block($alternative, 'alternative', self::TEXT));
    }

    public function isRestricted(): bool
    {
        return null !== $this->restriction;
    }
}
