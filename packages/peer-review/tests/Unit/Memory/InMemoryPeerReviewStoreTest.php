<?php

declare(strict_types=1);

namespace Phil\PeerReview\Tests\Unit\Memory;

use DateTimeImmutable;
use Phil\PeerReview\Allocation;
use Phil\PeerReview\Assessment;
use Phil\PeerReview\AssessmentKind;
use Phil\PeerReview\Calibration\CalibrationAttempt;
use Phil\PeerReview\Memory\InMemoryPeerReviewStore;
use Phil\PeerReview\Submission;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryPeerReviewStore::class)]
final class InMemoryPeerReviewStoreTest extends TestCase
{
    public function testSubmissionsAreReplacedByIdentifierAndListedInItsOrder(): void
    {
        $store = new InMemoryPeerReviewStore();
        $store->saveSubmission(new Submission('a', 'w-2', 'bob', null, new DateTimeImmutable()));
        $store->saveSubmission(new Submission('a', 'w-10', 'cy', null, new DateTimeImmutable()));
        $store->saveSubmission(new Submission('a', 'w-1', 'ada', 'first', new DateTimeImmutable()));
        $store->saveSubmission(new Submission('a', 'w-1', 'ada', 'second', new DateTimeImmutable()));
        $store->saveSubmission(new Submission('other', 'w-0', 'ada', null, new DateTimeImmutable()));

        self::assertSame(['w-1', 'w-10', 'w-2'], array_map(static fn (Submission $submission): string => $submission->id, $store->submissions('a')));
        self::assertSame('second', $store->submission('a', 'w-1')?->reference);
        self::assertNull($store->submission('a', 'w-0'));
        self::assertSame('w-10', $store->submissionOf('a', 'cy')?->id);
        self::assertNull($store->submissionOf('a', 'dee'));
        self::assertNull($store->submissionOf('none', 'ada'));
        self::assertSame([], $store->submissions('none'));
    }

    public function testNumericIdentifiersSortAsText(): void
    {
        $store = new InMemoryPeerReviewStore();
        $store->saveSubmission(new Submission('a', '9', 'bob', null, new DateTimeImmutable()));
        $store->saveSubmission(new Submission('a', '10', 'ada', null, new DateTimeImmutable()));

        self::assertSame(['10', '9'], array_map(static fn (Submission $submission): string => $submission->id, $store->submissions('a')));
    }

    public function testAllocationsAreKeptOnceBySubmissionThenReviewer(): void
    {
        $store = new InMemoryPeerReviewStore();
        $store->saveAllocations([new Allocation('a', 'w-2', 'ada'), new Allocation('a', 'w-1', 'cy'), new Allocation('a', 'w-1', 'bob')]);
        $store->saveAllocations([new Allocation('a', 'w-1', 'bob'), new Allocation('b', 'w-1', 'bob')]);

        self::assertSame(['w-1/bob', 'w-1/cy', 'w-2/ada'], array_map(static fn (Allocation $allocation): string => $allocation->submission.'/'.$allocation->reviewer, $store->allocations('a')));
        self::assertCount(1, $store->allocations('b'));
        self::assertSame([], $store->allocations('none'));
    }

    public function testAWorkWhoseIdentifierStartsAnotherSortsBeforeIt(): void
    {
        $store = new InMemoryPeerReviewStore();
        $store->saveAllocations([new Allocation('a', 'w-b', 'ada'), new Allocation('a', 'w', 'zed'), new Allocation('a', 'w-b', 'abe')]);

        self::assertSame(['w>zed', 'w-b>abe', 'w-b>ada'], array_map(static fn (Allocation $allocation): string => $allocation->submission.'>'.$allocation->reviewer, $store->allocations('a')));
    }

    public function testTheKeyOfAPairCannotBeForgedByAnIdentifier(): void
    {
        $store = new InMemoryPeerReviewStore();
        $store->saveAllocations([new Allocation('a', 'w', 'x y'), new Allocation('a', 'w x', 'y')]);

        self::assertCount(2, $store->allocations('a'));
    }

    public function testAnAssessmentReplacesTheSameReviewersOnTheSameWork(): void
    {
        $store = new InMemoryPeerReviewStore();
        $assessment = static fn (string $activity, string $submission, string $reviewer, string $comment): Assessment => new Assessment($activity, $submission, $reviewer, AssessmentKind::Peer, [], $comment, new DateTimeImmutable());
        $store->saveAssessment($assessment('a', 'w-2', 'ada', 'one'));
        $store->saveAssessment($assessment('a', 'w-1', 'cy', 'two'));
        $store->saveAssessment($assessment('a', 'w-1', 'bob', 'three'));
        $store->saveAssessment($assessment('a', 'w-1', 'cy', 'four'));
        $store->saveAssessment($assessment('b', 'w-1', 'cy', 'five'));

        self::assertSame(['three', 'four', 'one'], array_map(static fn (Assessment $kept): string => $kept->comment, $store->assessments('a')));
        self::assertSame([], $store->assessments('none'));
    }

    public function testAttemptsAreKeptInTheirOrderByReviewer(): void
    {
        $store = new InMemoryPeerReviewStore();
        $attempt = static fn (string $activity, string $example, string $reviewer): CalibrationAttempt => new CalibrationAttempt($activity, $example, $reviewer, [], 0.5, false, new DateTimeImmutable());
        $store->saveAttempt($attempt('a', 'z', 'bob'));
        $store->saveAttempt($attempt('a', 'y', 'cy'));
        $store->saveAttempt($attempt('a', 'x', 'bob'));
        $store->saveAttempt($attempt('b', 'w', 'bob'));

        self::assertSame(['z', 'x'], array_map(static fn (CalibrationAttempt $kept): string => $kept->example, $store->attempts('a', 'bob')));
        self::assertSame([], $store->attempts('a', 'dee'));
        self::assertSame([], $store->attempts('none', 'bob'));
    }
}
