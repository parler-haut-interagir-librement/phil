<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\AfterMethods;
use Phil\Bench\Attribute\BeforeMethods;
use stdClass;
use WeakReference;

/**
 * A subject of two milliseconds, among hooks that are slower, use more memory and leave a cycle to collect.
 */
#[BeforeMethods('waste')]
#[AfterMethods('waste')]
final class CostlySubject
{
    public static ?bool $collected = null;

    /** @var WeakReference<stdClass>|null */
    private ?WeakReference $garbage = null;

    public function benchSleep(): void
    {
        self::$collected = !$this->garbage?->get() instanceof stdClass;
        usleep(2000);
    }

    public function waste(): void
    {
        $filler = str_repeat('x', 32 * 1024 ** 2);
        usleep(200_000 + \strlen($filler) % 2);
        $cycle = new stdClass();
        $cycle->self = $cycle;

        $this->garbage = WeakReference::create($cycle);
    }
}
