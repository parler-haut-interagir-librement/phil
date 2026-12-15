<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Internal\Text;

/**
 * A toilet room, where it is and what it has.
 */
final readonly class Toilet
{
    public const int LOCATION = 120;

    private function __construct(
        public string $id,
        public string $location,
        public bool $wheelchair,
        public ?int $doorWidthMm,
        public bool $grabBars,
        public bool $adultChangingTable,
        public bool $allGender,
    ) {
    }

    /**
     * @param bool $wheelchair a turning space and a transfer space beside the toilet
     *
     * @throws InvalidAccessibilityInfo when a text or a measurement breaks its rule
     */
    public static function of(
        string $id,
        string $location,
        bool $wheelchair = false,
        ?int $doorWidthMm = null,
        bool $grabBars = false,
        bool $adultChangingTable = false,
        bool $allGender = false,
    ): self {
        return new self(
            Text::id($id, 'toilet id'),
            Text::line($location, 'toilet location', self::LOCATION),
            $wheelchair,
            null === $doorWidthMm ? null : Text::millimetres($doorWidthMm, 'door width'),
            $grabBars,
            $adultChangingTable,
            $allGender,
        );
    }
}
