<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Attribute;

use Phil\Bench\Attribute\AfterMethods;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\Warmup;
use Phil\Bench\Exception\InvalidSetting;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AfterMethods::class)]
#[CoversClass(BeforeMethods::class)]
#[CoversClass(Groups::class)]
#[CoversClass(Iterations::class)]
#[CoversClass(ParamProviders::class)]
#[CoversClass(Revs::class)]
#[CoversClass(Warmup::class)]
final class AttributesTest extends TestCase
{
    public function testTheSmallestNumbersAreAccepted(): void
    {
        self::assertSame(1, new Revs(1)->revolutions);
        self::assertSame(1, new Iterations(1)->iterations);
        self::assertSame(0, new Warmup(0)->revolutions);
    }

    public function testNoRevolutionIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidSetting('Revs is 1 or more, 0 given.'));

        new Revs(0);
    }

    public function testNoIterationIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidSetting('Iterations is 1 or more, 0 given.'));

        new Iterations(0);
    }

    public function testANegativeWarmupIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidSetting('Warmup is 0 or more, -1 given.'));

        new Warmup(-1);
    }

    public function testNamesAreAListEvenWhenTheArgumentsAreNamed(): void
    {
        self::assertSame(['a', 'b'], new ParamProviders(...['x' => 'a', 'y' => 'b'])->methods);
        self::assertSame(['a', 'b'], new BeforeMethods(...['x' => 'a', 'y' => 'b'])->methods);
        self::assertSame(['a', 'b'], new AfterMethods(...['x' => 'a', 'y' => 'b'])->methods);
        self::assertSame(['a', 'b'], new Groups(...['x' => 'a', 'y' => 'b'])->names);
    }
}
