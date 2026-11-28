<?php

declare(strict_types=1);

namespace Phil\PeerReview\Tests\Unit\Calibration;

use DateTimeImmutable;
use Phil\PeerReview\Calibration\CalibrationAttempt;
use Phil\PeerReview\Calibration\CalibrationPolicy;
use Phil\PeerReview\Calibration\CalibrationStatus;
use Phil\PeerReview\Calibration\Example;
use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Tests\Unit\Fixture\Activities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CalibrationAttempt::class)]
#[CoversClass(CalibrationPolicy::class)]
#[CoversClass(CalibrationStatus::class)]
#[CoversClass(Example::class)]
final class CalibrationTest extends TestCase
{
    public function testThePolicyHasItsDefaultsAndFindsItsExamples(): void
    {
        $example = new Example('only', Activities::scores(5, 5));
        $policy = new CalibrationPolicy([$example]);

        self::assertSame([$example], $policy->examples);
        self::assertSame(0.15, $policy->tolerance);
        self::assertSame(3, $policy->maxAttempts);
        self::assertTrue($policy->required);
        self::assertSame($example, $policy->example('only'));
        self::assertNull($policy->example('other'));
    }

    public function testThePolicyAcceptsItsBounds(): void
    {
        $examples = array_map(static fn (int $i): Example => new Example('e'.$i, Activities::scores(1, 1)), range(1, 20));

        self::assertCount(20, new CalibrationPolicy($examples, tolerance: 0.0, maxAttempts: 1)->examples);
        self::assertSame(10, new CalibrationPolicy($examples, tolerance: 1.0, maxAttempts: 10)->maxAttempts);
    }

    public function testThePolicyRefusesWhatCannotBe(): void
    {
        $example = new Example('e', Activities::scores(1, 1));
        $twenty = array_map(static fn (int $i): Example => new Example('e'.$i, Activities::scores(1, 1)), range(0, 20));
        $cases = [
            'A calibration has 1 to 20 examples.' => [[[]], [$twenty]],
            'The examples of a calibration have distinct identifiers.' => [[[$example, $example]]],
            'The tolerance of a calibration is 0 to 1.' => [[[$example], -0.01], [[$example], 1.01]],
            'A calibration allows 1 to 10 attempts on each example.' => [[[$example], 0.1, 0], [[$example], 0.1, 11]],
        ];

        foreach ($cases as $message => $argumentLists) {
            foreach ($argumentLists as $arguments) {
                try {
                    new CalibrationPolicy(...$arguments);
                    self::fail('An invalid calibration was accepted: '.$message);
                } catch (InvalidInput $invalid) {
                    self::assertSame($message, $invalid->getMessage());
                }
            }
        }
    }

    public function testAnExampleHasItsReference(): void
    {
        $example = new Example('e', Activities::scores(1, 1));

        self::assertSame('e', $example->id);
        self::assertEquals(Activities::scores(1, 1), $example->reference);

        try {
            new Example('', Activities::scores(1, 1));
            self::fail('An empty identifier was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertStringStartsWith('Example identifiers', $invalidInput->getMessage());
        }

        $this->expectExceptionMessageIsOrContains('Example "e" has its reference scores.');

        new Example('e', []);
    }

    public function testAnAttemptChecksWhatItKeeps(): void
    {
        $attempt = new CalibrationAttempt('essay-1', 'e', 'bob', Activities::scores(1, 1), 1.0, false, new DateTimeImmutable('2026-11-09T12:00:00+01:00'));

        self::assertSame(['essay-1', 'e', 'bob'], [$attempt->activity, $attempt->example, $attempt->reviewer]);
        self::assertEquals(Activities::scores(1, 1), $attempt->scores);
        self::assertSame('2026-11-09T11:00:00+00:00', $attempt->attemptedAt->format(\DATE_ATOM));
        self::assertSame(0.0, new CalibrationAttempt('essay-1', 'e', 'bob', [], 0.0, true, new DateTimeImmutable())->distance);

        foreach ([-0.01, 1.01] as $distance) {
            try {
                new CalibrationAttempt('essay-1', 'e', 'bob', [], $distance, false, new DateTimeImmutable());
                self::fail('A distance out of bounds was accepted.');
            } catch (InvalidInput $invalid) {
                self::assertSame('The distance of an attempt from its reference is 0 to 1.', $invalid->getMessage());
            }
        }

        $this->expectExceptionMessageIsOrContains('Example identifiers');

        new CalibrationAttempt('essay-1', '', 'bob', [], 0.5, false, new DateTimeImmutable());
    }

    public function testTheStatusFollowsTheAttemptsInTheOrderOfTheExamples(): void
    {
        $policy = new CalibrationPolicy([
            new Example('c', Activities::scores(1, 1)),
            new Example('a', Activities::scores(1, 1)),
            new Example('b', Activities::scores(1, 1)),
            new Example('d', Activities::scores(1, 1)),
        ], maxAttempts: 2);
        $attempt = static fn (string $example, bool $agreed): CalibrationAttempt => new CalibrationAttempt('essay-1', $example, 'bob', [], 0.5, $agreed, new DateTimeImmutable());

        $status = CalibrationStatus::of($policy, [
            $attempt('a', false), $attempt('a', true),
            $attempt('b', false), $attempt('b', false),
            $attempt('c', false),
        ]);

        self::assertSame(['a'], $status->agreed);
        self::assertSame(['b'], $status->exhausted);
        self::assertSame(['c', 'd'], $status->open);
        self::assertFalse($status->isComplete());
        self::assertFalse($status->agreedOnAll());
        self::assertTrue($status->hasSettled('a'));
        self::assertTrue($status->hasSettled('b'));
        self::assertFalse($status->hasSettled('c'));
        self::assertFalse($status->hasSettled('d'));
    }

    public function testACompleteStatusMayStillMissAnAgreement(): void
    {
        $exhausted = new CalibrationStatus(['a'], ['b'], []);
        $agreed = new CalibrationStatus(['a', 'b'], [], []);

        self::assertTrue($exhausted->isComplete());
        self::assertFalse($exhausted->agreedOnAll());
        self::assertTrue($agreed->isComplete());
        self::assertTrue($agreed->agreedOnAll());
        self::assertFalse(new CalibrationStatus([], [], ['a'])->agreedOnAll());
    }
}
