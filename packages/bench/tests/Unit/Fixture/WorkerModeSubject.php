<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\Warmup;
use Phil\Bench\Attribute\WorkerMode;

#[Revs(5)]
#[Warmup(1)]
#[WorkerMode(reset: 'reset')]
final class WorkerModeSubject
{
    /** @var list<string> */
    public static array $calls = [];

    /** @var list<string> */
    public static array $kept = [];

    public function prepare(): void
    {
        self::$calls[] = 'prepare';
    }

    public function reset(): void
    {
        self::$calls[] = 'reset';
        usleep(20_000);
    }

    #[BeforeMethods('prepare')]
    public function benchOneSite(mixed ...$arguments): void
    {
        self::$calls[] = json_encode($arguments, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<array-key, mixed> $parameters
     */
    #[WorkerMode(tenants: ['north', 'south'])]
    public function benchTwoTenants(array $parameters, string $tenant): void
    {
        self::$calls[] = $tenant;
    }

    #[WorkerMode]
    public function benchLeak(): void
    {
        self::$kept[] = str_repeat('x', 100_000);
    }

    #[WorkerMode]
    public function benchPeak(): void
    {
        self::$calls[] = (string) \strlen(str_repeat('x', 30_000_000));
        array_pop(self::$calls);
    }

    #[WorkerMode]
    #[Warmup(0)]
    #[BeforeMethods('benchCycles')]
    public function benchCycles(): void
    {
        $cycle = (object) ['data' => str_repeat('x', 100_000)];
        $cycle->self = $cycle;
    }
}
