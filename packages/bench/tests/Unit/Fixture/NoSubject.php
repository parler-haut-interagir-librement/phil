<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

final class NoSubject
{
    public static function anonymous(): object
    {
        return new class {
            public function benchAnonymous(): void
            {
                usleep(1);
            }
        };
    }
}
