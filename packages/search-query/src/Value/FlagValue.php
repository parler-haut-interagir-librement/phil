<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Value;

final readonly class FlagValue implements FilterValue
{
    public function __construct(public bool $on)
    {
    }

    public function write(): string
    {
        return $this->on ? 'yes' : 'no';
    }
}
