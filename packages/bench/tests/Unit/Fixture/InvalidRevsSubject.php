<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\Revs;

final class InvalidRevsSubject
{
    #[Revs(0)]
    public function benchIt(): void
    {
        usleep(1);
    }
}
