<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\ParamProviders;

final class MissingProviderSubject
{
    #[ParamProviders('absent')]
    public function benchIt(): void
    {
        usleep(1);
    }
}
