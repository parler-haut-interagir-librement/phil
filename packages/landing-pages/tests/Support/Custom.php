<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Support;

use Phil\LandingPages\Section\Section;
use Phil\LandingPages\Section\SectionKind;

/**
 * A section an application adds of its own.
 */
final readonly class Custom implements Section
{
    public function __construct(
        private int $items = 0,
    ) {
    }

    public function kind(): SectionKind
    {
        return SectionKind::Hero;
    }

    public function texts(): array
    {
        return ['custom'];
    }

    public function itemCount(): int
    {
        return $this->items;
    }
}
