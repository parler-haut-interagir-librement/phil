<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Tests\Unit;

use Phil\VirtualQueue\Exception\InvalidPolicy;
use Phil\VirtualQueue\QueuePolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(QueuePolicy::class)]
#[CoversClass(InvalidPolicy::class)]
final class QueuePolicyTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $policy = new QueuePolicy();

        self::assertSame(1_000, $policy->capacity);
        self::assertSame(8, $policy->maxPartySize);
        self::assertSame(600, $policy->returnWindow);
        self::assertSame(1, $policy->maxRequeues);
        self::assertSame(1, $policy->maxStepsBack);
        self::assertSame(120, $policy->serviceSeconds);
        self::assertSame(1_800, $policy->throughputWindow);
        self::assertSame(3, $policy->minSamples);
        self::assertSame(600, $policy->reminderSeconds);
        self::assertSame(3, $policy->reminderPositions);
        self::assertNull($policy->groupSize);
        self::assertNull($policy->groupOf(1));
        self::assertSame(1, $policy->lastGroup());
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function provideRanges(): iterable
    {
        yield 'capacity' => ['capacity', 1, 20_000];
        yield 'maxPartySize' => ['maxPartySize', 1, 1_000];
        yield 'returnWindow' => ['returnWindow', 30, 86_400];
        yield 'maxRequeues' => ['maxRequeues', 0, 10];
        yield 'serviceSeconds' => ['serviceSeconds', 1, 86_400];
        yield 'throughputWindow' => ['throughputWindow', 60, 86_400];
        yield 'minSamples' => ['minSamples', 1, 1_000];
        yield 'reminderSeconds' => ['reminderSeconds', 0, 86_400];
        yield 'reminderPositions' => ['reminderPositions', 0, 20_000];
        yield 'groupSize' => ['groupSize', 1, 20_000];
        yield 'maxStepsBack' => ['maxStepsBack', 0, 10];
    }

    #[DataProvider('provideRanges')]
    public function testEachSettingIsCheckedAtItsLimits(string $name, int $min, int $max): void
    {
        $base = ['capacity' => 20_000, 'reminderPositions' => 0];

        self::assertSame($min, get_object_vars($this->policy([$name => $min] + $base))[$name]);
        self::assertSame($max, get_object_vars($this->policy([$name => $max] + $base))[$name]);

        foreach ([$min - 1, $max + 1] as $value) {
            try {
                $this->policy([$name => $value] + $base);
                self::fail(\sprintf('%s = %d is refused.', $name, $value));
            } catch (InvalidPolicy $exception) {
                self::assertSame(\sprintf('The setting "%s" is from %d to %d, %d given.', $name, $min, $max, $value), $exception->getMessage());
            }
        }
    }

    public function testTheReminderPositionsAndTheGroupSizeStayWithinTheCapacity(): void
    {
        self::assertSame(50, new QueuePolicy(capacity: 50, reminderPositions: 50, groupSize: 50)->groupSize);

        $this->expectExceptionObject(InvalidPolicy::because('The setting "groupSize" is from 1 to 50, 51 given.'));
        new QueuePolicy(capacity: 50, reminderPositions: 0, groupSize: 51);
    }

    public function testTheReminderPositionsAreBoundByTheCapacity(): void
    {
        $this->expectExceptionObject(InvalidPolicy::because('The setting "reminderPositions" is from 0 to 50, 51 given.'));
        new QueuePolicy(capacity: 50, reminderPositions: 51);
    }

    public function testGroups(): void
    {
        $policy = new QueuePolicy(capacity: 25, groupSize: 10);

        self::assertSame(1, $policy->groupOf(1));
        self::assertSame(1, $policy->groupOf(10));
        self::assertSame(2, $policy->groupOf(11));
        self::assertSame(3, $policy->groupOf(25));
        self::assertSame(3, $policy->lastGroup());
        self::assertSame(2, new QueuePolicy(capacity: 20, groupSize: 10)->lastGroup());
        self::assertSame(3, new QueuePolicy(capacity: 21, groupSize: 10)->lastGroup());
        self::assertSame(1, new QueuePolicy(capacity: 1, reminderPositions: 0, groupSize: 1)->lastGroup());
    }

    /**
     * @param array<string, int> $settings
     */
    private function policy(array $settings): QueuePolicy
    {
        return new QueuePolicy(...$settings);
    }
}
