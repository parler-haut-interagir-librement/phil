<?php

declare(strict_types=1);

namespace Phil\Bench\Attribute;

use Attribute;

/**
 * The methods called, with the parameter set, after the measurement of each iteration.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class AfterMethods
{
    /** @var list<string> */
    public array $methods;

    public function __construct(string ...$methods)
    {
        $this->methods = array_values($methods);
    }
}
