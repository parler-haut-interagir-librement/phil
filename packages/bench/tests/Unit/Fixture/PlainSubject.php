<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

/**
 * A class without any attribute, whose text may name @Revs: only a line that starts with it is an annotation.
 */
final class PlainSubject
{
    public function benchNothing(): void
    {
        usleep(1);
    }
}
