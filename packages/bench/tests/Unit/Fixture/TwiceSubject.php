<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Generator;
use Phil\Bench\Attribute\ParamProviders;

final class TwiceSubject
{
    #[ParamProviders('sets')]
    public function benchIt(): void
    {
        usleep(1);
    }

    /**
     * @return Generator<string, array<string, int>>
     */
    public function sets(): Generator
    {
        yield 'one' => ['size' => 1];
        yield 'one' => ['size' => 2];
    }
}
