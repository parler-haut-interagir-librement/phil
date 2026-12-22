<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Generator;
use Phil\Bench\Attribute\ParamProviders;
use stdClass;

final class ObjectNameSubject
{
    #[ParamProviders('sets')]
    public function benchIt(): void
    {
        usleep(1);
    }

    /**
     * @return Generator<stdClass, array<string, int>>
     */
    public function sets(): Generator
    {
        yield new stdClass() => ['size' => 1];
    }
}
