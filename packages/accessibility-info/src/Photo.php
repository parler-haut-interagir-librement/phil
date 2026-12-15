<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Internal\Text;

/**
 * A photograph of the place and its description, which CAN-ASC-5.2.1 (clause 13) asks for together: a photo without
 * one tells a blind visitor nothing.
 */
final readonly class Photo
{
    public const int REFERENCE = 255;

    public const int DESCRIPTION = 1000;

    private function __construct(
        public string $reference,
        public string $description,
    ) {
    }

    /**
     * @param string $reference the application's reference to the picture, such as a path or a URL
     *
     * @throws InvalidAccessibilityInfo when a text breaks its rule
     */
    public static function of(string $reference, string $description): self
    {
        return new self(Text::line($reference, 'photo reference', self::REFERENCE), Text::block($description, 'photo description', self::DESCRIPTION));
    }
}
