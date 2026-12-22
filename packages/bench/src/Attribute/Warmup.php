<?php

declare(strict_types=1);

namespace Phil\Bench\Attribute;

use Attribute;
use Phil\Bench\Exception\InvalidSetting;

/**
 * How many times the subject is called before the clock starts, in the process of each iteration.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class Warmup
{
    public function __construct(public int $revolutions)
    {
        InvalidSetting::unlessAtLeast(0, $revolutions, 'Warmup');
    }
}
