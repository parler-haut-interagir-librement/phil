<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Internal\Text;

/**
 * A way in and out, measured rather than judged: the visitor decides from the steps and the door width whether it
 * suits them.
 */
final readonly class Entrance
{
    public const int LABEL = 120;

    public const int DESCRIPTION = 2000;

    public const int MAX_STEPS = 200;

    private function __construct(
        public string $id,
        public string $label,
        public bool $main,
        public int $steps,
        public ?int $stepHeightMm,
        public ?int $doorWidthMm,
        public bool $ramp,
        public bool $automaticDoor,
        public ?string $description,
    ) {
    }

    /**
     * @param int  $steps        the steps without a ramp or a lift beside them; 0 for a step-free way
     * @param ?int $stepHeightMm the height of the highest step, when there are steps
     * @param ?int $doorWidthMm  the clear width of the narrowest door
     *
     * @throws InvalidAccessibilityInfo when a text or a measurement breaks its rule
     */
    public static function of(
        string $id,
        string $label,
        bool $main = false,
        int $steps = 0,
        ?int $stepHeightMm = null,
        ?int $doorWidthMm = null,
        bool $ramp = false,
        bool $automaticDoor = false,
        ?string $description = null,
    ): self {
        if ($steps < 0 || $steps > self::MAX_STEPS) {
            throw InvalidAccessibilityInfo::because(\sprintf('an entrance has from 0 to %d steps', self::MAX_STEPS));
        }

        if (0 === $steps && null !== $stepHeightMm) {
            throw InvalidAccessibilityInfo::because('an entrance without steps has no step height');
        }

        return new self(
            Text::id($id, 'entrance id'),
            Text::line($label, 'entrance label', self::LABEL),
            $main,
            $steps,
            null === $stepHeightMm ? null : Text::millimetres($stepHeightMm, 'step height'),
            null === $doorWidthMm ? null : Text::millimetres($doorWidthMm, 'door width'),
            $ramp,
            $automaticDoor,
            null === $description ? null : Text::block($description, 'entrance description', self::DESCRIPTION),
        );
    }

    public function isStepFree(): bool
    {
        return 0 === $this->steps;
    }
}
