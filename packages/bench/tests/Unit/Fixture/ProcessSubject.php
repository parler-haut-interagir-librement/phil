<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\Warmup;
use RuntimeException;

/**
 * What a benchmark may do to the process that measures it.
 */
#[Revs(1)]
#[Iterations(1)]
#[Warmup(0)]
final class ProcessSubject
{
    private static int $calls = 0;

    public function benchPrint(): void
    {
        echo str_repeat('printed', 10_000);
    }

    public function benchOnlyOnce(): void
    {
        if (++self::$calls > 1) {
            throw new RuntimeException('The process already measured a benchmark.');
        }
    }

    public function benchIrregular(): void
    {
        usleep(random_int(1_000, 200_000));
    }

    public function benchThrow(): never
    {
        throw new RuntimeException("Broken \xFF subject");
    }

    public function benchExit(): never
    {
        exit(3);
    }

    public function benchFatal(): void
    {
        ini_set('memory_limit', '16M');
        echo str_repeat('x', 64 * 1024 ** 2);
    }

    public function benchHang(): void
    {
        sleep(20);
    }

    public function benchEnvironment(): void
    {
        if ('off' !== getenv('XDEBUG_MODE') || '12' !== \ini_get('precision') || 'a=b"\\c;' !== \ini_get('user_agent')) {
            throw new RuntimeException('The process has other settings.');
        }
    }
}
