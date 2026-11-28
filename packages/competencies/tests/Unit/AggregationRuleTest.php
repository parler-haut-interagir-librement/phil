<?php

declare(strict_types=1);

namespace Phil\Competencies\Tests\Unit;

use Phil\Competencies\AggregationKind;
use Phil\Competencies\AggregationRule;
use Phil\Competencies\Exception\InvalidFramework;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AggregationRule::class)]
#[CoversClass(InvalidFramework::class)]
final class AggregationRuleTest extends TestCase
{
    public function testAllNeedsEveryChild(): void
    {
        $rule = AggregationRule::all();

        self::assertSame(AggregationKind::All, $rule->kind);
        self::assertSame(0, $rule->count);
        self::assertSame('all', $rule->toString());
        self::assertTrue($rule->isMetBy(3, 3));
        self::assertFalse($rule->isMetBy(2, 3));
        self::assertFalse($rule->isMetBy(0, 0));
    }

    public function testManualNeverCountsChildren(): void
    {
        $rule = AggregationRule::manual();

        self::assertSame(AggregationKind::Manual, $rule->kind);
        self::assertSame(0, $rule->count);
        self::assertFalse($rule->isMetBy(3, 3));
    }

    public function testAtLeastWithoutChildrenIsNeverMet(): void
    {
        self::assertFalse(AggregationRule::atLeast(1)->isMetBy(1, 0));
    }

    public function testAtLeastNeedsItsCount(): void
    {
        $rule = AggregationRule::atLeast(2);

        self::assertSame(AggregationKind::AtLeast, $rule->kind);
        self::assertSame(2, $rule->count);
        self::assertSame('at-least:2', $rule->toString());
        self::assertTrue($rule->isMetBy(2, 4));
        self::assertTrue($rule->isMetBy(3, 4));
        self::assertFalse($rule->isMetBy(1, 4));
        self::assertFalse(AggregationRule::atLeast(1)->isMetBy(0, 0));
    }

    public function testManualIsNeverMet(): void
    {
        $rule = AggregationRule::manual();

        self::assertSame(AggregationKind::Manual, $rule->kind);
        self::assertSame('manual', $rule->toString());
        self::assertFalse($rule->isMetBy(3, 3));
    }

    public function testTheBoundsOfAtLeast(): void
    {
        self::assertSame(1, AggregationRule::atLeast(1)->count);
        self::assertSame(10_000, AggregationRule::atLeast(10_000)->count);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function outOfBounds(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'above the bound' => [10_001];
    }

    #[DataProvider('outOfBounds')]
    public function testACountOutOfBoundsIsRefused(int $count): void
    {
        $this->expectException(InvalidFramework::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('an aggregation rule asks for between 1 and 10000 children, not %d', $count));

        AggregationRule::atLeast($count);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function written(): iterable
    {
        yield 'all' => ['all', 'all'];
        yield 'all in capitals with spaces' => ['  ALL ', 'all'];
        yield 'manual' => ['Manual', 'manual'];
        yield 'at least' => ['at-least:3', 'at-least:3'];
        yield 'at least in capitals' => [' AT-LEAST:12 ', 'at-least:12'];
        yield 'six digits' => ['at-least:999999', 'error'];
    }

    #[DataProvider('written')]
    public function testTheWrittenFormReadsBack(string $written, string $expected): void
    {
        if ('error' === $expected) {
            $this->expectExceptionMessageIsOrContains('not 999999');
        }

        self::assertSame($expected, AggregationRule::fromString($written)->toString());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformed(): iterable
    {
        yield 'empty' => [''];
        yield 'unknown' => ['some'];
        yield 'zero' => ['at-least:0'];
        yield 'leading zero' => ['at-least:01'];
        yield 'seven digits' => ['at-least:1234567'];
        yield 'without a count' => ['at-least:'];
        yield 'text after' => ['at-least:2x'];
        yield 'text before' => ['xat-least:2'];
    }

    #[DataProvider('malformed')]
    public function testAMalformedRuleIsRefused(string $written): void
    {
        $this->expectExceptionMessageIsOrContains('an aggregation rule is written "all", "at-least:N" or "manual"');

        AggregationRule::fromString($written);
    }
}
