<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;

#[Revs(7)]
#[Iterations(4)]
#[Groups('parent')]
abstract class ParentSubject
{
    public function benchInherited(): void
    {
        usleep(1);
    }
}
