<?php

declare(strict_types=1);

namespace Phil\Bench\Attribute;

use Attribute;

/**
 * The methods that provide the parameter sets of the subject, as an array or a generator of arrays; a subject with
 * several providers is measured with every combination of their sets.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class ParamProviders
{
    /** @var list<string> */
    public array $methods;

    public function __construct(string ...$methods)
    {
        $this->methods = array_values($methods);
    }
}
