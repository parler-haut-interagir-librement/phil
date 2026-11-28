<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Tests\Unit;

use Phil\SpacedRepetition\Exception\InvalidInput;
use Phil\SpacedRepetition\Parameters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Parameters::class)]
#[CoversClass(InvalidInput::class)]
final class ParametersTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $parameters = new Parameters();

        self::assertSame(Parameters::DEFAULT_WEIGHTS, $parameters->weights);
        self::assertSame(0.9, $parameters->desiredRetention);
        self::assertSame(36_500, $parameters->maximumInterval);
        self::assertSame([60, 600], $parameters->learningSteps);
        self::assertSame([600], $parameters->relearningSteps);
        self::assertTrue($parameters->enableFuzz);
        self::assertTrue($parameters->enableShortTerm);
    }

    public function testEveryDefaultWeightIsWithinItsBounds(): void
    {
        self::assertCount(21, Parameters::WEIGHT_BOUNDS);

        foreach (Parameters::DEFAULT_WEIGHTS as $index => $weight) {
            self::assertGreaterThanOrEqual(Parameters::WEIGHT_BOUNDS[$index][0], $weight);
            self::assertLessThanOrEqual(Parameters::WEIGHT_BOUNDS[$index][1], $weight);
        }
    }

    public function testIntegerWeightsAreReadAsFloats(): void
    {
        $weights = Parameters::DEFAULT_WEIGHTS;
        $weights[4] = 7;

        self::assertSame(7.0, new Parameters($weights)->weights[4]);
    }

    public function testNineteenWeightsAreFsrsFiveWithItsDecay(): void
    {
        $five = \array_slice(Parameters::DEFAULT_WEIGHTS, 0, 19);

        self::assertSame([...$five, 0.0, 0.5], new Parameters($five)->weights);
    }

    public function testTheBoundsOfEachWeightAreInclusive(): void
    {
        foreach (Parameters::WEIGHT_BOUNDS as $index => [$min, $max]) {
            $weights = Parameters::DEFAULT_WEIGHTS;
            $weights[$index] = $min;
            self::assertSame($min, new Parameters($weights)->weights[$index]);
            $weights[$index] = $max;
            self::assertSame($max, new Parameters($weights)->weights[$index]);
        }
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function invalidWeights(): iterable
    {
        $weights = Parameters::DEFAULT_WEIGHTS;

        yield 'not a list' => [['a' => 1.0] + $weights, 'The weights are a list.'];
        yield 'twenty' => [\array_slice($weights, 0, 20), 'The weights are 21 FSRS-6 weights or 19 FSRS-5 weights.'];
        yield 'twenty-two' => [[...$weights, 0.1], 'The weights are 21 FSRS-6 weights or 19 FSRS-5 weights.'];
        yield 'empty' => [[], 'The weights are 21 FSRS-6 weights or 19 FSRS-5 weights.'];

        $text = $weights;
        $text[3] = '8';
        yield 'a string' => [$text, 'The weight w3 is a number.'];

        foreach ([0, 4, 7, 12, 16, 20] as $index) {
            [$min, $max] = Parameters::WEIGHT_BOUNDS[$index];
            $low = $weights;
            $low[$index] = $min - 0.0001;
            yield 'w'.$index.' below' => [$low, \sprintf('The weight w%d is between %s and %s.', $index, $min, $max)];
            $high = $weights;
            $high[$index] = $max + 0.0001;
            yield 'w'.$index.' above' => [$high, \sprintf('The weight w%d is between %s and %s.', $index, $min, $max)];
        }

        $nan = $weights;
        $nan[9] = \NAN;
        yield 'not a number' => [$nan, 'The weight w9 is between 0 and 0.8.'];
    }

    /**
     * @param array<mixed> $weights
     */
    #[DataProvider('invalidWeights')]
    public function testWeightsOutOfTheirBoundsAreRefused(array $weights, string $message): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        /* @phpstan-ignore argument.type */
        new Parameters($weights);
    }

    public function testTheRetentionBoundsAreInclusive(): void
    {
        self::assertSame(0.7, new Parameters(desiredRetention: 0.7)->desiredRetention);
        self::assertSame(0.99, new Parameters(desiredRetention: 0.99)->desiredRetention);
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function invalidRetentions(): iterable
    {
        yield 'below' => [0.6999];
        yield 'above' => [0.9901];
        yield 'not a number' => [\NAN];
    }

    #[DataProvider('invalidRetentions')]
    public function testARetentionOutOfItsBoundsIsRefused(float $retention): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('The desired retention is between 0.7 and 0.99.');

        new Parameters(desiredRetention: $retention);
    }

    public function testTheMaximumIntervalBoundsAreInclusive(): void
    {
        self::assertSame(1, new Parameters(maximumInterval: 1)->maximumInterval);
        self::assertSame(36_500, new Parameters(maximumInterval: 36_500)->maximumInterval);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidIntervals(): iterable
    {
        yield 'zero' => [0];
        yield 'above' => [36_501];
    }

    #[DataProvider('invalidIntervals')]
    public function testAMaximumIntervalOutOfItsBoundsIsRefused(int $interval): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('The maximum interval is between 1 and 36500 days.');

        new Parameters(maximumInterval: $interval);
    }

    public function testStepsMayBeEmptyOrUpToTenOfLessThanADay(): void
    {
        $ten = [1, 2, 3, 4, 5, 6, 7, 8, 9, 86_399];
        $parameters = new Parameters(learningSteps: [], relearningSteps: $ten, enableFuzz: false, enableShortTerm: false);

        self::assertSame([], $parameters->learningSteps);
        self::assertSame($ten, $parameters->relearningSteps);
        self::assertFalse($parameters->enableFuzz);
        self::assertFalse($parameters->enableShortTerm);
    }

    /**
     * @return iterable<string, array{array<mixed>, array<mixed>, string}>
     */
    public static function invalidSteps(): iterable
    {
        yield 'eleven learning steps' => [array_fill(0, 11, 60), [], 'The learning steps are a list of at most 10 durations.'];
        yield 'relearning steps not a list' => [[], [1 => 60], 'The relearning steps are a list of at most 10 durations.'];
        yield 'a zero step' => [[0], [], 'A learning step lasts from 1 to 86399 seconds.'];
        yield 'a day' => [[], [86_400], 'A relearning step lasts from 1 to 86399 seconds.'];
        yield 'a float' => [[60.0], [], 'A learning step lasts from 1 to 86399 seconds.'];
    }

    /**
     * @param array<mixed> $learning
     * @param array<mixed> $relearning
     */
    #[DataProvider('invalidSteps')]
    public function testInvalidStepsAreRefused(array $learning, array $relearning, string $message): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        /* @phpstan-ignore argument.type, argument.type */
        new Parameters(learningSteps: $learning, relearningSteps: $relearning);
    }
}
