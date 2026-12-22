<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\ParamProviders;

final class BinaryNameSubject
{
    #[ParamProviders('sets')]
    public function benchIt(): void
    {
        usleep(1);
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function sets(): array
    {
        return ["\xFF" => ['size' => 1]];
    }
}
