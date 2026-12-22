<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\ParamProviders;

final class ScalarProviderSubject
{
    #[ParamProviders('sets')]
    public function benchIt(): void
    {
        usleep(1);
    }

    public function sets(): int
    {
        return 1;
    }
}
