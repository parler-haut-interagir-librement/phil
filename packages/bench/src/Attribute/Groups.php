<?php

declare(strict_types=1);

namespace Phil\Bench\Attribute;

use Attribute;

/**
 * The groups a run may be narrowed to.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class Groups
{
    /** @var list<string> */
    public array $names;

    public function __construct(string ...$names)
    {
        $this->names = array_values($names);
    }
}
