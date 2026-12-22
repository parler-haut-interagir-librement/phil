<?php

declare(strict_types=1);

namespace Phil\Bench\Attribute;

use Attribute;
use Phil\Bench\Exception\InvalidSetting;

/**
 * How many times the subject is measured, each time in a PHP process of its own.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class Iterations
{
    public function __construct(public int $iterations)
    {
        InvalidSetting::unlessAtLeast(1, $iterations, 'Iterations');
    }
}
