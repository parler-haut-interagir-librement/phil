<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo\Exception;

use OutOfBoundsException;

/**
 * A removal that names an entrance, a toilet, a photo, an offer or a disruption the information lacks.
 */
final class UnknownEntry extends OutOfBoundsException implements AccessibilityInfoException
{
    public function __construct(
        public readonly string $kind,
        public readonly string $id,
    ) {
        parent::__construct(\sprintf('The accessibility information has no %s "%s".', $kind, $id));
    }
}
