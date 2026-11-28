<?php

declare(strict_types=1);

namespace Phil\PeerReview\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\PeerReview\Activity;
use Phil\PeerReview\ActivityPolicy;
use Phil\PeerReview\Calibration\CalibrationPolicy;
use Phil\PeerReview\Calibration\Example;
use Phil\PeerReview\Phase;
use Phil\PeerReview\PhaseWindow;
use Phil\PeerReview\Schedule;
use Phil\ProposalReview\Criterion;
use Phil\ProposalReview\Score;

/**
 * An activity of November 2026: submission until the 10th, or the 8th when two days of calibration follow, assessment a week,
 * grading a week. The rubric scores the content out of 10, weighing twice, and the form out of 5.
 */
final class Activities
{
    public const string DURING_SUBMISSION = '2026-11-03T12:00:00+00:00';

    public const string DURING_CALIBRATION = '2026-11-09T12:00:00+00:00';

    public const string DURING_ASSESSMENT = '2026-11-12T12:00:00+00:00';

    public const string DURING_GRADING = '2026-11-20T12:00:00+00:00';

    public const string AFTER = '2026-12-01T12:00:00+00:00';

    public static function schedule(bool $calibration = false): Schedule
    {
        $windows = [new PhaseWindow(Phase::Submission, new DateTimeImmutable('2026-11-01T00:00:00+00:00'), new DateTimeImmutable($calibration ? '2026-11-08T00:00:00+00:00' : '2026-11-10T00:00:00+00:00'))];

        if ($calibration) {
            $windows[] = new PhaseWindow(Phase::Calibration, new DateTimeImmutable('2026-11-08T00:00:00+00:00'), new DateTimeImmutable('2026-11-10T00:00:00+00:00'));
        }

        $windows[] = new PhaseWindow(Phase::Assessment, new DateTimeImmutable('2026-11-10T00:00:00+00:00'), new DateTimeImmutable('2026-11-17T00:00:00+00:00'));
        $windows[] = new PhaseWindow(Phase::Grading, new DateTimeImmutable('2026-11-17T00:00:00+00:00'), new DateTimeImmutable('2026-11-24T00:00:00+00:00'));

        return new Schedule($windows);
    }

    /**
     * @return non-empty-list<Criterion>
     */
    public static function rubric(): array
    {
        return [new Criterion('content', 2, 0, 10), new Criterion('form', 1, 0, 5)];
    }

    /**
     * @return list<Score>
     */
    public static function scores(int $content, int $form): array
    {
        return [new Score('content', $content), new Score('form', $form)];
    }

    public static function activity(ActivityPolicy $policy = new ActivityPolicy()): Activity
    {
        return new Activity('essay-1', self::schedule($policy->calibration instanceof CalibrationPolicy), self::rubric(), $policy);
    }

    public static function calibration(bool $required = true, int $maxAttempts = 2): CalibrationPolicy
    {
        return new CalibrationPolicy(
            [new Example('example-a', self::scores(8, 4)), new Example('example-b', self::scores(2, 1))],
            tolerance: 0.1,
            maxAttempts: $maxAttempts,
            required: $required,
        );
    }
}
