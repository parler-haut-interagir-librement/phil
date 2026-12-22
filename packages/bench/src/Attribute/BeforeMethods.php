<?php

declare(strict_types=1);

namespace Phil\Bench\Attribute;

use Attribute;

/**
 * The methods called, with the parameter set, before the warm-up of each iteration, outside of the measured time.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class BeforeMethods
{
    /** @var list<string> */
    public array $methods;

    public function __construct(string ...$methods)
    {
        $this->methods = array_values($methods);
    }
}
