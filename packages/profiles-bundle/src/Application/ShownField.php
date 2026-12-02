<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Application;

use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;

/**
 * A field of a profile as a viewer sees it: its name, what it holds, its value and its audience.
 */
final readonly class ShownField
{
    public function __construct(
        public string $name,
        public FieldType $type,
        public string $value,
        public Audience $audience,
    ) {
    }
}
