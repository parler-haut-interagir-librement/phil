<?php

declare(strict_types=1);

namespace Phil\Milestones\Tests\Unit;

use DateTimeImmutable;
use Phil\Milestones\Exception\InvalidMilestone;
use Phil\Milestones\ProductionStatus;
use Phil\Milestones\ProductionThreshold;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductionThreshold::class)]
final class ProductionThresholdTest extends TestCase
{
    private const string DEADLINE = '2027-05-01T00:00:00+00:00';

    public function testValues(): void
    {
        $deadline = new DateTimeImmutable(self::DEADLINE);
        $threshold = new ProductionThreshold('Item-42', 10, $deadline);

        self::assertSame('Item-42', $threshold->itemId);
        self::assertSame(10, $threshold->minimumOrders);
        self::assertSame($deadline, $threshold->deadline);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validItemIds(): iterable
    {
        yield 'one character' => ['A'];
        yield 'uuid' => ['0193B5E2-7C1A-7D3E-9F00-1A2B3C4D5E6F'];
        yield 'separators' => ['sku_1.2:blue-xl'];
        yield 'longest' => [str_repeat('z', 128)];
    }

    #[DataProvider('validItemIds')]
    public function testValidItemIds(string $id): void
    {
        self::assertSame($id, new ProductionThreshold($id, 1, new DateTimeImmutable(self::DEADLINE))->itemId);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidItemIds(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('z', 129)];
        yield 'leading dot' => ['.a'];
        yield 'space' => ['a b'];
        yield 'slash' => ['a/b'];
        yield 'trailing newline' => ["a\n"];
        yield 'leading newline' => ["\na"];
    }

    #[DataProvider('invalidItemIds')]
    public function testInvalidItemIds(string $id): void
    {
        $this->expectException(InvalidMilestone::class);
        $this->expectExceptionMessageIsOrContains('An item identifier must be a letter or digit, then up to 127 letters, digits, "_", ".", ":" or "-"; "'.substr($id, 0, 140).'" is not.');

        new ProductionThreshold($id, 1, new DateTimeImmutable(self::DEADLINE));
    }

    public function testALongItemIdIsCutInTheMessage(): void
    {
        $this->expectExceptionMessageIsOrContains('"'.str_repeat('/', 140).'" is not.');

        new ProductionThreshold(str_repeat('/', 300), 1, new DateTimeImmutable(self::DEADLINE));
    }

    public function testTheMinimumIsOneOrMore(): void
    {
        $this->expectException(InvalidMilestone::class);
        $this->expectExceptionMessageIsOrContains('The minimum of orders of the item "run" is 0; it must be 1 or more.');

        new ProductionThreshold('run', 0, new DateTimeImmutable(self::DEADLINE));
    }

    /**
     * @return iterable<string, array{int, string, ProductionStatus}>
     */
    public static function statuses(): iterable
    {
        yield 'no order, well before' => [0, '2027-04-01T00:00:00+00:00', ProductionStatus::Open];
        yield 'one short, a second before' => [9, '2027-04-30T23:59:59+00:00', ProductionStatus::Open];
        yield 'one short, at the deadline' => [9, self::DEADLINE, ProductionStatus::Cancelled];
        yield 'one short, after' => [9, '2027-06-01T00:00:00+00:00', ProductionStatus::Cancelled];
        yield 'the minimum, before' => [10, '2027-04-01T00:00:00+00:00', ProductionStatus::Confirmed];
        yield 'the minimum, after' => [10, '2027-06-01T00:00:00+00:00', ProductionStatus::Confirmed];
        yield 'beyond the minimum' => [11, '2027-04-01T00:00:00+00:00', ProductionStatus::Confirmed];
        yield 'one short, a second before in another zone' => [9, '2027-04-30T19:59:59-04:00', ProductionStatus::Open];
        yield 'one short, at the deadline in another zone' => [9, '2027-04-30T20:00:00-04:00', ProductionStatus::Cancelled];
    }

    #[DataProvider('statuses')]
    public function testStatus(int $orders, string $now, ProductionStatus $status): void
    {
        self::assertSame($status, new ProductionThreshold('run', 10, new DateTimeImmutable(self::DEADLINE))->status($orders, new DateTimeImmutable($now)));
    }

    public function testRemaining(): void
    {
        $threshold = new ProductionThreshold('run', 10, new DateTimeImmutable(self::DEADLINE));

        self::assertSame(10, $threshold->remaining(0));
        self::assertSame(1, $threshold->remaining(9));
        self::assertSame(0, $threshold->remaining(10));
        self::assertSame(0, $threshold->remaining(25));
    }

    public function testCounts(): void
    {
        $threshold = new ProductionThreshold('run', 10, new DateTimeImmutable(self::DEADLINE));

        self::assertTrue($threshold->counts(new DateTimeImmutable('2027-04-30T23:59:59+00:00')));
        self::assertFalse($threshold->counts(new DateTimeImmutable(self::DEADLINE)));
        self::assertFalse($threshold->counts(new DateTimeImmutable('2027-05-01T00:00:01+00:00')));
    }

    public function testStatusRefusesNegativeOrders(): void
    {
        $this->expectException(InvalidMilestone::class);
        $this->expectExceptionMessageIsOrContains('A number of orders is 0 or more; -1 is not.');

        new ProductionThreshold('run', 10, new DateTimeImmutable(self::DEADLINE))->status(-1, new DateTimeImmutable(self::DEADLINE));
    }

    public function testRemainingRefusesNegativeOrders(): void
    {
        $this->expectException(InvalidMilestone::class);

        new ProductionThreshold('run', 10, new DateTimeImmutable(self::DEADLINE))->remaining(-1);
    }

    public function testZeroOrdersAreAccepted(): void
    {
        self::assertSame(ProductionStatus::Cancelled, new ProductionThreshold('run', 1, new DateTimeImmutable(self::DEADLINE))->status(0, new DateTimeImmutable(self::DEADLINE)));
    }
}
