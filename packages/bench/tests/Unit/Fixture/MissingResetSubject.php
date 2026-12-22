<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\WorkerMode;

final class MissingResetSubject
{
    #[WorkerMode(reset: 'absent')]
    public function benchNothing(): void
    {
        echo 'nothing';
    }
}
