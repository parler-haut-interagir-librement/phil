<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\AfterMethods;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\Warmup;

#[Revs(20)]
#[BeforeMethods('setUp')]
final class AttributesSubject extends ParentSubject
{
    #[Revs(3)]
    #[Iterations(2)]
    #[Warmup(0)]
    #[Groups('fast', 'own')]
    #[BeforeMethods('prepare', 'setUp')]
    #[AfterMethods('tearDown')]
    public function benchOwn(): void
    {
        usleep(1);
    }

    public function setUp(): void
    {
        usleep(1);
    }

    public function prepare(): void
    {
        usleep(1);
    }

    public function tearDown(): void
    {
        usleep(1);
    }

    public function rebench(): void
    {
        $this->benchHidden();
    }

    private function benchHidden(): void
    {
        usleep(1);
    }
}
