<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

/** @Groups({"old"}) */
final class AnnotatedClassSubject
{
    public function benchIt(): void
    {
        usleep(1);
    }
}
