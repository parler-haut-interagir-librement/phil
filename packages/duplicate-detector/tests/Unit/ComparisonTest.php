<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit;

use Phil\DuplicateDetector\Comparison;
use Phil\DuplicateDetector\Exception\InvalidConfiguration;
use Phil\DuplicateDetector\FieldOutcome;
use Phil\DuplicateDetector\FieldScore;
use Phil\DuplicateDetector\Verdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Comparison::class)]
#[CoversClass(InvalidConfiguration::class)]
final class ComparisonTest extends TestCase
{
    public function testContradictionsAndAgreementsComeTheStrongestFirst(): void
    {
        $fields = [
            new FieldScore('a', FieldOutcome::Compared, 0.1, 1, -1.0),
            new FieldScore('b', FieldOutcome::Compared, 1.0, 0, 2.0),
            new FieldScore('c', FieldOutcome::Missing),
            new FieldScore('d', FieldOutcome::Compared, 0.0, 1, -5.0),
            new FieldScore('e', FieldOutcome::Compared, 1.0, 0, 7.0),
            new FieldScore('f', FieldOutcome::Compared, 0.2, 1, -3.0),
            new FieldScore('g', FieldOutcome::Compared, 0.9, 0, 4.0),
        ];
        $comparison = new Comparison('l', 'r', $fields, 3.0, Verdict::Distinct);

        self::assertSame(['l', 'r', 3.0, Verdict::Distinct, $fields], [$comparison->left, $comparison->right, $comparison->score, $comparison->verdict, $comparison->fields]);
        self::assertSame(['d', 'f', 'a'], array_map(static fn (FieldScore $field): string => $field->field, $comparison->contradictions()));
        self::assertSame(['e', 'g', 'b'], array_map(static fn (FieldScore $field): string => $field->field, $comparison->agreements()));
    }

    public function testNoContradiction(): void
    {
        $comparison = new Comparison('l', 'r', [new FieldScore('b', FieldOutcome::Compared, 1.0, 0, 2.0)], 2.0, Verdict::Distinct);

        self::assertSame([], $comparison->contradictions());
    }

    /**
     * @return iterable<string, array{float, float, float}>
     */
    public static function probabilities(): iterable
    {
        yield 'no evidence' => [0.0, 0.5, 0.5];
        yield 'one bit on even odds' => [1.0, 0.5, 2 / 3];
        yield 'ten bits on a rare prior' => [10.0, 0.001, 1024 * (1 / 999) / (1 + 1024 * (1 / 999))];
        yield 'against' => [-2.0, 0.2, 0.25 * 0.25 / (1 + 0.25 * 0.25)];
        yield 'beyond the floats' => [5000.0, 0.5, 1.0];
    }

    #[DataProvider('probabilities')]
    public function testTheProbabilityFromAPrior(float $score, float $prior, float $probability): void
    {
        self::assertEqualsWithDelta($probability, new Comparison('l', 'r', [], $score, Verdict::Review)->probability($prior), 1e-12);
    }

    /**
     * @return iterable<string, array{float, string}>
     */
    public static function refusedPriors(): iterable
    {
        yield 'zero' => [0.0, '0'];
        yield 'one' => [1.0, '1'];
        yield 'not a number' => [\NAN, 'NAN'];
    }

    #[DataProvider('refusedPriors')]
    public function testAPriorOutOfItsBoundsIsRefused(float $prior, string $got): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains('The share of duplicates expected is above 0 and below 1; got '.$got.'.');

        new Comparison('l', 'r', [], 1.0, Verdict::Review)->probability($prior);
    }
}
