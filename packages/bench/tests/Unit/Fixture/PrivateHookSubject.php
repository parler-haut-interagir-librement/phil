<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\AfterMethods;

final class PrivateHookSubject
{
    #[AfterMethods('hidden')]
    public function benchIt(): void
    {
        $this->hidden();
    }

    private function hidden(): void
    {
        usleep(1);
    }
}
