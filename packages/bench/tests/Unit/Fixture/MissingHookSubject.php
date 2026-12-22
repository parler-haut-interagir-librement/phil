<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\BeforeMethods;

final class MissingHookSubject
{
    #[BeforeMethods('absent')]
    public function benchIt(): void
    {
        usleep(1);
    }
}
