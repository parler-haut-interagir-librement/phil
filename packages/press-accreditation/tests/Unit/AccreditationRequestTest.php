<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Tests\Unit;

use Phil\PressAccreditation\AccreditationRequest;
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Exception\RefusedTransition;
use Phil\PressAccreditation\Internal\Rules;
use Phil\PressAccreditation\Medium;
use Phil\PressAccreditation\Reason;
use Phil\PressAccreditation\Role;
use Phil\PressAccreditation\Status;
use Phil\PressAccreditation\Step;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccreditationRequest::class)]
#[CoversClass(Step::class)]
#[CoversClass(Rules::class)]
final class AccreditationRequestTest extends TestCase
{
    public function testARequestIsPendingWithItsProofs(): void
    {
        $request = $this->request();

        self::assertSame('u-1', $request->applicant);
        self::assertSame('Ana Silva', $request->badgeName);
        self::assertSame('Le Devoir', $request->outlet);
        self::assertSame(Role::Photographer, $request->role);
        self::assertSame([Medium::Print, Medium::Online], $request->media);
        self::assertSame(['https://www.ledevoir.com/culture/1', 'https://www.ledevoir.com/culture/2'], $request->proofs);
        self::assertNull($request->badge);
        self::assertSame(Status::Pending, $request->status());
        self::assertSame('2027-05-01T10:00:00-04:00', $request->submittedAt()->format(\DATE_ATOM));
        self::assertSame('2027-05-01T10:00:00-04:00', $request->changedAt()->format(\DATE_ATOM));
        self::assertFalse($request->wasAppealed());
        self::assertCount(1, $request->steps);
        self::assertNull($request->steps[0]->by);
        self::assertNull($request->steps[0]->reason);
    }

    public function testTextsAreKeptOnOneLine(): void
    {
        $request = AccreditationRequest::submitted('u-1', "  Ana \t Silva\n", ' Le   Devoir ', Role::Reporter, [Medium::Online], [], Moments::at('2027-05-01'));

        self::assertSame(['Ana Silva', 'Le Devoir'], [$request->badgeName, $request->outlet]);
    }

    public function testNamesOutsideLatinOneAreTaken(): void
    {
        $request = AccreditationRequest::submitted('u-1', 'Ādam Łukasz Ś', 'Gazeta Œ', Role::Reporter, [Medium::Online], [], Moments::at('2027-05-01'));

        self::assertSame(['Ādam Łukasz Ś', 'Gazeta Œ'], [$request->badgeName, $request->outlet]);
    }

    public function testTheMomentIsKeptToTheSecondWithItsOffset(): void
    {
        $request = AccreditationRequest::submitted('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [], Moments::at('2027-05-01 10:00:07.654321'));

        self::assertSame('2027-05-01 10:00:07.000000 -04:00', $request->submittedAt()->format('Y-m-d H:i:s.u P'));
    }

    public function testTheProofsAreKeptInTheirNormalForm(): void
    {
        $request = AccreditationRequest::submitted('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], ['HTTPS://Example.COM:443/a'], Moments::at('2027-05-01'));

        self::assertSame(['https://example.com/a'], $request->proofs);
    }

    public function testTheSameProofIsGivenOnce(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('"https://example.com/a" is among the proofs twice'));

        AccreditationRequest::submitted('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], ['https://example.com/a', 'https://EXAMPLE.com/a'], Moments::at('2027-05-01'));
    }

    public function testAtMostFiveProofsAreShown(): void
    {
        $proofs = array_map(static fn (int $index): string => 'https://example.com/'.$index, range(1, 5));

        self::assertCount(5, AccreditationRequest::submitted('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], $proofs, Moments::at('2027-05-01'))->proofs);

        $this->expectExceptionObject(InvalidAccreditation::because('more than 5 proofs'));

        AccreditationRequest::submitted('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [...$proofs, 'https://example.com/6'], Moments::at('2027-05-01'));
    }

    public function testAProofIsAPublicWebAddress(): void
    {
        try {
            AccreditationRequest::submitted('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], ['https://user:secret@example.com/a'], Moments::at('2027-05-01'));
            self::fail('A link with a password was taken.');
        } catch (InvalidAccreditation $invalidAccreditation) {
            self::assertStringStartsWith('a proof is not a public web address: ', $invalidAccreditation->reason);
        }
    }

    public function testARequestNamesAMedium(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('a request names at least one medium'));

        AccreditationRequest::submitted('u-1', 'Ana', 'Le Devoir', Role::Reporter, [], [], Moments::at('2027-05-01'));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function brokenParts(): iterable
    {
        yield 'an e-mail address as the applicant' => ['ana@example.com', 'Ana', 'Le Devoir', 'the id of an applicant, "ana@example.com", is not 1 to 64 letters, digits, "-" or "_"'];
        yield 'an id starting with a dash' => ['-u1', 'Ana', 'Le Devoir', 'the id of an applicant, "-u1", is not 1 to 64 letters, digits, "-" or "_"'];
        yield 'an id of 65 characters' => [str_repeat('a', 65), 'Ana', 'Le Devoir', \sprintf('the id of an applicant, "%s", is not 1 to 64 letters, digits, "-" or "_"', str_repeat('a', 65))];
        yield 'an id ending with a new line' => ["u-1\n", 'Ana', 'Le Devoir', "the id of an applicant, \"u-1\n\", is not 1 to 64 letters, digits, \"-\" or \"_\""];
        yield 'a name that is not UTF-8' => ['u-1', "Ana \xC3", 'Le Devoir', 'the name on a badge is not UTF-8'];
        yield 'a name with a control character' => ['u-1', "Ana\u{7}", 'Le Devoir', 'the name on a badge holds a control character'];
        yield 'an empty name' => ['u-1', " \n ", 'Le Devoir', 'the name on a badge is empty'];
        yield 'a name too long' => ['u-1', str_repeat('é', 101), 'Le Devoir', 'the name on a badge is longer than 100 characters'];
        yield 'an outlet too long' => ['u-1', 'Ana', str_repeat('o', 151), 'an outlet is longer than 150 characters'];
    }

    #[DataProvider('brokenParts')]
    public function testABrokenPartIsRefused(string $applicant, string $name, string $outlet, string $reason): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because($reason));

        AccreditationRequest::submitted($applicant, $name, $outlet, Role::Reporter, [Medium::Online], [], Moments::at('2027-05-01'));
    }

    public function testTheLongestPartsAreTaken(): void
    {
        $request = AccreditationRequest::submitted(str_repeat('a', 64), str_repeat('é', 100), str_repeat('o', 150), Role::Reporter, [Medium::Online], [], Moments::at('2027-05-01'));

        self::assertSame(64, \strlen($request->applicant));
        self::assertSame(100, mb_strlen($request->badgeName));
        self::assertSame(150, mb_strlen($request->outlet));
    }

    public function testAnApprovalDropsTheProofsAndHoldsABadge(): void
    {
        $approved = $this->request()->approved('r-1', 7, Moments::at('2027-05-02 09:00'));

        self::assertSame(Status::Approved, $approved->status());
        self::assertSame([], $approved->proofs);
        self::assertSame(7, $approved->badge);
        self::assertSame('r-1', $approved->steps[1]->by);
        self::assertNull($approved->steps[1]->reason);
        self::assertSame('2027-05-02T09:00:00-04:00', $approved->changedAt()->format(\DATE_ATOM));
        self::assertSame('2027-05-01T10:00:00-04:00', $approved->submittedAt()->format(\DATE_ATOM));
    }

    public function testARefusalDropsTheProofsAndGivesItsReason(): void
    {
        $refused = $this->request()->refused('r-1', Reason::OutsideScope, Moments::at('2027-05-02'));

        self::assertSame(Status::Refused, $refused->status());
        self::assertSame([], $refused->proofs);
        self::assertNull($refused->badge);
        self::assertSame(Reason::OutsideScope, $refused->steps[1]->reason);
        self::assertSame('r-1', $refused->steps[1]->by);
    }

    public function testOnlyAPendingRequestIsDecided(): void
    {
        $approved = $this->request()->approved('r-1', 1, Moments::at('2027-05-02'));

        $this->expectExceptionObject(new RefusedTransition('u-1', 'only a pending request is decided'));

        $approved->refused('r-2', Reason::Duplicate, Moments::at('2027-05-03'));
    }

    public function testAnApprovedRequestIsNotApprovedAgain(): void
    {
        $approved = $this->request()->approved('r-1', 1, Moments::at('2027-05-02'));

        $this->expectExceptionObject(new RefusedTransition('u-1', 'only a pending request is decided'));

        $approved->approved('r-2', 2, Moments::at('2027-05-03'));
    }

    public function testAnAccreditationIsWithdrawnWithItsReasonAndKeepsItsBadge(): void
    {
        $withdrawn = $this->request()->approved('r-1', 3, Moments::at('2027-05-02'))->withdrawn('r-2', Reason::BadgeMisuse, Moments::at('2027-06-12'));

        self::assertSame(Status::Withdrawn, $withdrawn->status());
        self::assertSame(3, $withdrawn->badge);
        self::assertSame(['r-2', Reason::BadgeMisuse], [$withdrawn->steps[2]->by, $withdrawn->steps[2]->reason]);
    }

    public function testOnlyAnApprovedAccreditationIsWithdrawn(): void
    {
        $this->expectExceptionObject(new RefusedTransition('u-1', 'only an approved accreditation is withdrawn'));

        $this->request()->withdrawn('r-1', Reason::ConductBreach, Moments::at('2027-05-02'));
    }

    public function testTheApplicantCancelsAPendingRequestOrAnAccreditation(): void
    {
        $cancelled = $this->request()->cancelled(Moments::at('2027-05-02'));

        self::assertSame(Status::Cancelled, $cancelled->status());
        self::assertSame([], $cancelled->proofs);
        self::assertNull($cancelled->steps[1]->by);

        $given = $this->request()->approved('r-1', 4, Moments::at('2027-05-02'))->cancelled(Moments::at('2027-05-03'));

        self::assertSame(Status::Cancelled, $given->status());
        self::assertSame(4, $given->badge);
    }

    public function testACancellationIsFinal(): void
    {
        $cancelled = $this->request()->cancelled(Moments::at('2027-05-02'));

        $this->expectExceptionObject(new RefusedTransition('u-1', 'only a pending request or an approved accreditation is cancelled'));

        $cancelled->cancelled(Moments::at('2027-05-03'));
    }

    public function testARefusedRequestIsNotCancelled(): void
    {
        $this->expectExceptionObject(new RefusedTransition('u-1', 'only a pending request or an approved accreditation is cancelled'));

        $this->request()->refused('r-1', Reason::Duplicate, Moments::at('2027-05-02'))->cancelled(Moments::at('2027-05-03'));
    }

    public function testARefusalIsAppealedOnceWithItsProofsAgainForAnotherReviewer(): void
    {
        $appealed = $this->request()->refused('r-1', Reason::NoProofOfPublication, Moments::at('2027-05-02'))->appealed(['https://example.com/new'], Moments::at('2027-05-03'));

        self::assertSame(Status::Pending, $appealed->status());
        self::assertTrue($appealed->wasAppealed());
        self::assertSame(['https://example.com/new'], $appealed->proofs);
        self::assertSame('2027-05-03T00:00:00-04:00', $appealed->changedAt()->format(\DATE_ATOM));
        self::assertSame('2027-05-01T10:00:00-04:00', $appealed->submittedAt()->format(\DATE_ATOM));

        $approved = $appealed->approved('r-2', 1, Moments::at('2027-05-04'));

        self::assertSame(Status::Approved, $approved->status());
        self::assertTrue($approved->wasAppealed());

        $this->expectExceptionObject(new RefusedTransition('u-1', 'an appeal is decided by another reviewer'));

        $appealed->refused('r-1', Reason::NoProofOfPublication, Moments::at('2027-05-04'));
    }

    public function testAWithdrawalIsAppealedAndTheBadgeComesBack(): void
    {
        $appealed = $this->request()
            ->approved('r-1', 5, Moments::at('2027-05-02'))
            ->withdrawn('r-2', Reason::ConductBreach, Moments::at('2027-06-12'))
            ->appealed([], Moments::at('2027-06-12 12:00'));

        self::assertSame(Status::Pending, $appealed->status());
        self::assertSame(5, $appealed->badge);
        self::assertSame(5, $appealed->approved('r-1', 9, Moments::at('2027-06-12 13:00'))->badge);

        $this->expectExceptionObject(new RefusedTransition('u-1', 'an appeal is decided by another reviewer'));

        $appealed->approved('r-2', 9, Moments::at('2027-06-12 13:00'));
    }

    public function testARequestIsAppealedOnce(): void
    {
        $refusedAgain = $this->request()
            ->refused('r-1', Reason::Duplicate, Moments::at('2027-05-02'))
            ->appealed([], Moments::at('2027-05-03'))
            ->refused('r-2', Reason::Duplicate, Moments::at('2027-05-04'));

        $this->expectExceptionObject(new RefusedTransition('u-1', 'a request is appealed once'));

        $refusedAgain->appealed([], Moments::at('2027-05-05'));
    }

    public function testOnlyARefusalOrAWithdrawalIsAppealed(): void
    {
        $this->expectExceptionObject(new RefusedTransition('u-1', 'only a refusal or a withdrawal is appealed'));

        $this->request()->appealed([], Moments::at('2027-05-02'));
    }

    public function testAStepDoesNotComeBeforeTheOneItFollows(): void
    {
        self::assertSame(Status::Approved, $this->request()->approved('r-1', 1, Moments::at('2027-05-01 10:00'))->status());

        $this->expectExceptionObject(InvalidAccreditation::at('steps[1]', 'it comes before the step it follows'));

        $this->request()->approved('r-1', 1, Moments::at('2027-05-01 09:59:59'));
    }

    public function testAReviewerIsNamedByAnOpaqueId(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('the id of a reviewer, "Bob Smith", is not 1 to 64 letters, digits, "-" or "_"'));

        $this->request()->approved('Bob Smith', 1, Moments::at('2027-05-02'));
    }

    /**
     * @return iterable<string, array{list<Step>, string}>
     */
    public static function brokenTrails(): iterable
    {
        $asked = Step::of(Status::Pending, Moments::at('2027-05-01'));
        $approved = Step::of(Status::Approved, Moments::at('2027-05-02'), 'r-1');
        $refused = Step::of(Status::Refused, Moments::at('2027-05-02'), 'r-1', Reason::Duplicate);
        $appeal = Step::of(Status::Pending, Moments::at('2027-05-03'));

        yield 'no step' => [[], 'a request has at least one step'];
        yield 'a start other than the request' => [[$approved], 'steps[0]: "approved" does not follow "nothing"'];
        yield 'a step twice' => [[$asked, $asked], 'steps[1]: "pending" does not follow "pending"'];
        yield 'a withdrawal before an approval' => [[$asked, Step::of(Status::Withdrawn, Moments::at('2027-05-02'), 'r-1', Reason::Duplicate)], 'steps[1]: "withdrawn" does not follow "pending"'];
        yield 'a step after a cancellation' => [[$asked, Step::of(Status::Cancelled, Moments::at('2027-05-02')), $appeal], 'steps[2]: "pending" does not follow "cancelled"'];
        yield 'a decision of nobody' => [[$asked, Step::of(Status::Approved, Moments::at('2027-05-02'))], 'steps[1]: a decision names its reviewer'];
        yield 'a request by a reviewer' => [[Step::of(Status::Pending, Moments::at('2027-05-01'), 'r-1')], 'steps[0]: a step of the applicant names no reviewer'];
        yield 'a cancellation by a reviewer' => [[$asked, Step::of(Status::Cancelled, Moments::at('2027-05-02'), 'r-1')], 'steps[1]: a step of the applicant names no reviewer'];
        yield 'a refusal without a reason' => [[$asked, Step::of(Status::Refused, Moments::at('2027-05-02'), 'r-1')], 'steps[1]: a refusal or a withdrawal gives its reason'];
        yield 'an approval with a reason' => [[$asked, Step::of(Status::Approved, Moments::at('2027-05-02'), 'r-1', Reason::Duplicate)], 'steps[1]: only a refusal or a withdrawal gives a reason'];
        yield 'a request with a reason' => [[Step::of(Status::Pending, Moments::at('2027-05-01'), reason: Reason::Duplicate)], 'steps[0]: only a refusal or a withdrawal gives a reason'];
        yield 'a second appeal' => [[$asked, $refused, $appeal, Step::of(Status::Refused, Moments::at('2027-05-04'), 'r-2', Reason::Duplicate), Step::of(Status::Pending, Moments::at('2027-05-05'))], 'steps[4]: a request is appealed once'];
        yield 'an appeal decided by the reviewer appealed' => [[$asked, $refused, $appeal, Step::of(Status::Approved, Moments::at('2027-05-04'), 'r-1')], 'steps[3]: an appeal is decided by another reviewer'];
        yield 'a step out of order' => [[$asked, Step::of(Status::Approved, Moments::at('2027-04-30'), 'r-1')], 'steps[1]: it comes before the step it follows'];
    }

    /**
     * @param list<Step> $steps
     */
    #[DataProvider('brokenTrails')]
    public function testABrokenTrailIsRefused(array $steps, string $message): void
    {
        $parts = explode(': ', $message, 2);
        $this->expectExceptionObject(2 === \count($parts) ? InvalidAccreditation::at($parts[0], $parts[1]) : InvalidAccreditation::because($message));

        AccreditationRequest::of('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [], 2 === \count($steps) && Status::Approved === $steps[1]->status ? 1 : null, $steps);
    }

    public function testATrailOfEveryStepIsTaken(): void
    {
        $request = AccreditationRequest::of('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [], 2, [
            Step::of(Status::Pending, Moments::at('2027-05-01')),
            Step::of(Status::Approved, Moments::at('2027-05-01'), 'r-1'),
            Step::of(Status::Withdrawn, Moments::at('2027-05-02'), 'r-1', Reason::FalseInformation),
            Step::of(Status::Pending, Moments::at('2027-05-03')),
            Step::of(Status::Approved, Moments::at('2027-05-04'), 'r-2'),
            Step::of(Status::Cancelled, Moments::at('2027-05-05')),
        ]);

        self::assertSame(Status::Cancelled, $request->status());
        self::assertTrue($request->wasAppealed());
        self::assertSame(2, $request->badge);
    }

    public function testTheReviewerAppealedMayStillWithdrawLater(): void
    {
        $request = $this->request()
            ->refused('r-1', Reason::Duplicate, Moments::at('2027-05-02'))
            ->appealed([], Moments::at('2027-05-03'))
            ->approved('r-2', 1, Moments::at('2027-05-04'))
            ->withdrawn('r-1', Reason::ConductBreach, Moments::at('2027-05-05'));

        self::assertSame(Status::Withdrawn, $request->status());
    }

    public function testAnApprovedRequestHoldsABadge(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('an approved request holds a badge'));

        AccreditationRequest::of('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [], null, [
            Step::of(Status::Pending, Moments::at('2027-05-01')),
            Step::of(Status::Approved, Moments::at('2027-05-02'), 'r-1'),
            Step::of(Status::Cancelled, Moments::at('2027-05-03')),
        ]);
    }

    public function testOnlyAnApprovedRequestHoldsABadge(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('only an approved request holds a badge'));

        AccreditationRequest::of('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [], 1, [Step::of(Status::Pending, Moments::at('2027-05-01'))]);
    }

    public function testABadgeNumberIsOneOrMore(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('a badge number is 1 or more'));

        AccreditationRequest::of('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [], 0, [
            Step::of(Status::Pending, Moments::at('2027-05-01')),
            Step::of(Status::Approved, Moments::at('2027-05-02'), 'r-1'),
        ]);
    }

    public function testTheProofsAreDroppedAtTheDecision(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('the proofs are dropped at the decision'));

        AccreditationRequest::of('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], ['https://example.com/a'], null, [
            Step::of(Status::Pending, Moments::at('2027-05-01')),
            Step::of(Status::Refused, Moments::at('2027-05-02'), 'r-1', Reason::Duplicate),
        ]);
    }

    private function request(): AccreditationRequest
    {
        return AccreditationRequest::submitted(
            'u-1',
            'Ana Silva',
            'Le Devoir',
            Role::Photographer,
            [Medium::Online, Medium::Print, Medium::Online],
            ['https://www.ledevoir.com/culture/1', 'https://www.ledevoir.com/culture/2'],
            Moments::at('2027-05-01 10:00'),
        );
    }
}
