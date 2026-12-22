<?php

declare(strict_types=1);

namespace Phil\Bench\Attribute;

use Attribute;
use Phil\Bench\Exception\InvalidSetting;

/**
 * How many times one iteration calls the subject; the time of the iteration is divided by it.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class Revs
{
    public function __construct(public int $revolutions)
    {
        InvalidSetting::unlessAtLeast(1, $revolutions, 'Revs');
    }
}
