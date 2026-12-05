<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit;

use Phil\DuplicateDetector\FieldOutcome;
use Phil\DuplicateDetector\FieldScore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldScore::class)]
#[CoversClass(FieldOutcome::class)]
final class FieldScoreTest extends TestCase
{
    public function testAFieldNotComparedWeighsNothing(): void
    {
        $score = new FieldScore('email', FieldOutcome::Missing);

        self::assertSame('email', $score->field);
        self::assertSame(FieldOutcome::Missing, $score->outcome);
        self::assertNull($score->similarity);
        self::assertNull($score->level);
        self::assertSame(0.0, $score->weight);
        self::assertFalse($score->contradicts());
        self::assertFalse($score->supports());
    }

    public function testTheSignOfTheWeightSaysWhichWayItSpeaks(): void
    {
        $for = new FieldScore('name', FieldOutcome::Compared, 0.97, 0, 6.5);
        $against = new FieldScore('name', FieldOutcome::Compared, 0.2, 2, -4.2);

        self::assertSame([0.97, 0], [$for->similarity, $for->level]);
        self::assertTrue($for->supports());
        self::assertFalse($for->contradicts());
        self::assertTrue($against->contradicts());
        self::assertFalse($against->supports());
    }

    public function testTheOutcomesHaveStableValues(): void
    {
        self::assertSame(['compared', 'missing', 'sensitive'], array_map(static fn (FieldOutcome $outcome): string => $outcome->value, FieldOutcome::cases()));
    }
}
