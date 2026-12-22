<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

final class AnnotatedMethodSubject
{
    /**
     * Measured with the wrong settings if the next line was ignored.
     *
     * @Revs(1000)
     */
    public function benchIt(): void
    {
        usleep(1);
    }
}
