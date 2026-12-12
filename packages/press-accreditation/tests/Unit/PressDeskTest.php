<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Tests\Unit;

use Phil\PressAccreditation\AccreditationPolicy;
use Phil\PressAccreditation\AccreditationRequest;
use Phil\PressAccreditation\Coverage;
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Exception\RefusedTransition;
use Phil\PressAccreditation\Exception\UnknownApplicant;
use Phil\PressAccreditation\Medium;
use Phil\PressAccreditation\PressDesk;
use Phil\PressAccreditation\Reason;
use Phil\PressAccreditation\Role;
use Phil\PressAccreditation\Status;
use Phil\PressAccreditation\Step;
use Phil\PressAccreditation\View\Badge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PressDesk::class)]
#[CoversClass(Coverage::class)]
#[CoversClass(Badge::class)]
final class PressDeskTest extends TestCase
{
    public function testADeskStartsEmpty(): void
    {
        $desk = PressDesk::of('summer-fest', Moments::at('2027-06-13 22:00'));

        self::assertSame('summer-fest', $desk->event);
        self::assertSame('2027-06-13 00:00:00 UTC', $desk->endsOn->format('Y-m-d H:i:s T'));
        self::assertEquals(new AccreditationPolicy(), $desk->policy);
        self::assertSame([], $desk->requests);
        self::assertSame([], $desk->coverage);
        self::assertSame(0, $desk->badgesIssued);
        self::assertSame(['pending' => 0, 'approved' => 0, 'refused' => 0, 'withdrawn' => 0, 'cancelled' => 0], $desk->counts());
    }

    public function testTheEventIsNamedByAnOpaqueId(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('the id of an event, "Summer fest", is not 1 to 64 letters, digits, "-" or "_"'));

        PressDesk::of('Summer fest', Moments::at('2027-06-13'));
    }

    public function testTheReviewersReadThePendingRequestsTheLongestWaitingFirst(): void
    {
        $desk = $this->desk()
            ->submit('u-3', 'Chloé', 'CIBL', Role::Audio, [Medium::Radio], ['https://cibl.example/1'], Moments::at('2027-05-01 09:00'))
            ->submit('u-0', 'Dan', 'Blog', Role::Creator, [Medium::Video], ['https://dan.example/1'], Moments::at('2027-05-01 09:00'))
            ->refuse('u-2', 'r-1', Reason::NoProofOfPublication, Moments::at('2027-05-02'))
            ->appeal('u-2', ['https://bo.example/2'], Moments::at('2027-05-03'));

        self::assertSame(['u-0', 'u-3', 'u-1', 'u-2'], array_map(static fn (AccreditationRequest $request): string => $request->applicant, $desk->reviewQueue()));
        self::assertSame(['https://bo.example/2'], $desk->reviewQueue()[3]->proofs);
        self::assertSame(['pending' => 4, 'approved' => 0, 'refused' => 0, 'withdrawn' => 0, 'cancelled' => 0], $desk->counts());
    }

    public function testTheDoorReadsTheBadgesByNumber(): void
    {
        $desk = $this->desk()
            ->approve('u-2', 'r-1', Moments::at('2027-05-02'))
            ->approve('u-1', 'r-1', Moments::at('2027-05-02'));

        self::assertEquals([
            new Badge(1, 'u-2', 'Bo Tremblay', 'Le Blogue', Role::Reporter),
            new Badge(2, 'u-1', 'Ana Silva', 'Le Devoir', Role::Photographer),
        ], $desk->badges());
        self::assertSame(2, $desk->badgesIssued);
        self::assertSame([], $desk->reviewQueue());
        self::assertTrue($desk->hasAccess('u-1'));
        self::assertFalse($desk->hasAccess('u-9'));
    }

    public function testABadgeNumberIsNeverGivenTwice(): void
    {
        $desk = $this->desk()
            ->approve('u-1', 'r-1', Moments::at('2027-05-02'))
            ->withoutRequest('u-1')
            ->approve('u-2', 'r-1', Moments::at('2027-05-02'));

        self::assertSame(2, $desk->request('u-2')?->badge);
        self::assertSame(2, $desk->badgesIssued);
    }

    public function testAnAccreditationWithdrawnThenAppealedGetsItsBadgeBack(): void
    {
        $desk = $this->desk()
            ->approve('u-1', 'r-1', Moments::at('2027-05-02'))
            ->approve('u-2', 'r-1', Moments::at('2027-05-02'))
            ->withdraw('u-1', 'r-1', Reason::BadgeMisuse, Moments::at('2027-06-12'));

        self::assertFalse($desk->hasAccess('u-1'));
        self::assertCount(1, $desk->badges());

        $desk = $desk->appeal('u-1', ['https://www.ledevoir.com/3'], Moments::at('2027-06-12 12:00'))->approve('u-1', 'r-2', Moments::at('2027-06-12 13:00'));

        self::assertSame(1, $desk->request('u-1')?->badge);
        self::assertSame(2, $desk->badgesIssued);
        self::assertSame([1, 2], array_map(static fn (Badge $badge): int => $badge->number, $desk->badges()));
    }

    public function testTheAppealAsksForTheProofsOfThePolicy(): void
    {
        $desk = $this->desk()->refuse('u-1', 'r-1', Reason::Duplicate, Moments::at('2027-05-02'));

        $this->expectExceptionObject(InvalidAccreditation::because('the desk asks for 1 links to published work'));

        $desk->appeal('u-1', [], Moments::at('2027-05-03'));
    }

    public function testTheAppealComesAfterTheRequestsClose(): void
    {
        $desk = $this->desk(new AccreditationPolicy(closesOn: Moments::at('2027-05-01')))
            ->refuse('u-1', 'r-1', Reason::Duplicate, Moments::at('2027-05-02'))
            ->appeal('u-1', ['https://example.com/a'], Moments::at('2027-05-20'));

        self::assertSame(Status::Pending, $desk->request('u-1')?->status());
    }

    public function testARoleIsAccreditedUpToItsPlaces(): void
    {
        $desk = $this->desk(new AccreditationPolicy(capacity: ['photographer' => 1]))
            ->submit('u-3', 'Chloé', 'La Presse', Role::Photographer, [Medium::Print], ['https://lapresse.example/1'], Moments::at('2027-05-01'))
            ->approve('u-1', 'r-1', Moments::at('2027-05-02'))
            ->approve('u-2', 'r-1', Moments::at('2027-05-02'));

        try {
            $desk->approve('u-3', 'r-1', Moments::at('2027-05-02'));
            self::fail('A photographer was accredited past the places.');
        } catch (RefusedTransition $refusedTransition) {
            self::assertSame('the 1 places of the role "photographer" are taken', $refusedTransition->reason);
        }

        $desk = $desk->cancel('u-1', Moments::at('2027-05-03'))->approve('u-3', 'r-1', Moments::at('2027-05-03'));

        self::assertTrue($desk->hasAccess('u-3'));
    }

    public function testAStateIsCheckedBeforeThePlaces(): void
    {
        $desk = $this->desk(new AccreditationPolicy(capacity: ['photographer' => 1]))->approve('u-1', 'r-1', Moments::at('2027-05-02'));

        $this->expectExceptionObject(new RefusedTransition('u-1', 'only a pending request is decided'));

        $desk->approve('u-1', 'r-1', Moments::at('2027-05-03'));
    }

    public function testASubmissionFollowsThePolicy(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('the desk does not accredit the role "creator"'));

        $this->desk(new AccreditationPolicy([Role::Reporter, Role::Photographer]))->submit('u-5', 'Eve', 'Chaîne', Role::Creator, [Medium::Video], ['https://eve.example/1'], Moments::at('2027-05-01'));
    }

    public function testASubmissionAfterTheRequestsCloseIsRefused(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('the requests are closed'));

        $this->desk(new AccreditationPolicy(closesOn: Moments::at('2027-05-01')))->submit('u-5', 'Eve', 'Chaîne', Role::Creator, [Medium::Video], ['https://eve.example/1'], Moments::at('2027-05-02'));
    }

    public function testAPersonHasOneRequest(): void
    {
        $this->expectExceptionObject(new RefusedTransition('u-1', 'the person has a request already'));

        $this->desk()->submit('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], ['https://example.com/a'], Moments::at('2027-05-02'));
    }

    public function testARefusedPersonAppealsRatherThanAsksAgain(): void
    {
        $desk = $this->desk()->refuse('u-1', 'r-1', Reason::Duplicate, Moments::at('2027-05-02'));

        $this->expectExceptionObject(new RefusedTransition('u-1', 'the person has a request already'));

        $desk->submit('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], ['https://example.com/a'], Moments::at('2027-05-03'));
    }

    public function testAPersonWhoCancelledAsksAgain(): void
    {
        $desk = $this->desk()
            ->cancel('u-1', Moments::at('2027-05-02'))
            ->submit('u-1', 'Ana Silva', 'Radio-Canada', Role::Reporter, [Medium::Radio], ['https://example.com/a'], Moments::at('2027-05-03'));

        $request = $desk->request('u-1');
        self::assertNotNull($request);
        self::assertSame(['Radio-Canada', Status::Pending], [$request->outlet, $request->status()]);
        self::assertCount(1, $request->steps);
        self::assertSame(['u-1', 'u-2'], array_map(static fn (AccreditationRequest $request): string => $request->applicant, $desk->requests));
    }

    public function testADecisionNamesAKnownApplicant(): void
    {
        $this->expectExceptionObject(new UnknownApplicant('u-9'));

        $this->desk()->approve('u-9', 'r-1', Moments::at('2027-05-02'));
    }

    public function testEachDecisionKeepsItsStep(): void
    {
        $desk = $this->desk()
            ->refuse('u-1', 'r-1', Reason::OutsideScope, Moments::at('2027-05-02'))
            ->approve('u-2', 'r-1', Moments::at('2027-05-02'))
            ->withdraw('u-2', 'r-2', Reason::ConductBreach, Moments::at('2027-06-12'));

        self::assertEquals(Step::of(Status::Refused, Moments::at('2027-05-02'), 'r-1', Reason::OutsideScope), $desk->request('u-1')?->steps[1]);
        self::assertEquals(Step::of(Status::Withdrawn, Moments::at('2027-06-12'), 'r-2', Reason::ConductBreach), $desk->request('u-2')?->steps[2]);
        self::assertSame(['pending' => 0, 'approved' => 0, 'refused' => 1, 'withdrawn' => 1, 'cancelled' => 0], $desk->counts());
    }

    public function testAnErasureRemovesTheRequestAndRunsAgainSafely(): void
    {
        $desk = $this->desk()->withoutRequest('u-1');

        self::assertNull($desk->request('u-1'));
        self::assertSame(['u-2'], array_map(static fn (AccreditationRequest $request): string => $request->applicant, $desk->requests));
        self::assertEquals($desk, $desk->withoutRequest('u-1'));
    }

    public function testAnAccreditedPersonAddsTheCoverageOfTheirOutlet(): void
    {
        $desk = $this->desk()
            ->approve('u-1', 'r-1', Moments::at('2027-05-02'))
            ->withCoverage('u-1', 'https://www.ledevoir.com/fest', Medium::Online)
            ->withCoverage('u-1', 'https://www.ledevoir.com/fest-photos', Medium::Online)
            ->withCoverage('u-1', 'HTTPS://www.ledevoir.com/fest', Medium::Print);

        self::assertEquals([
            Coverage::of('Le Devoir', 'https://www.ledevoir.com/fest', Medium::Print),
            Coverage::of('Le Devoir', 'https://www.ledevoir.com/fest-photos', Medium::Online),
        ], $desk->coverage);

        $desk = $desk->withoutCoverage('https://www.ledevoir.com/fest');

        self::assertSame(['https://www.ledevoir.com/fest-photos'], array_map(static fn (Coverage $piece): string => $piece->url, $desk->coverage));
        self::assertEquals($desk, $desk->withoutCoverage('https://www.ledevoir.com/fest'));
    }

    public function testOnlyAnAccreditedPersonAddsCoverage(): void
    {
        $this->expectExceptionObject(new RefusedTransition('u-1', 'only an accredited person adds coverage'));

        $this->desk()->withCoverage('u-1', 'https://www.ledevoir.com/fest', Medium::Online);
    }

    public function testThePurgeComesTheSetDaysAfterTheEvent(): void
    {
        $desk = $this->desk();

        self::assertFalse($desk->isDueForPurge(Moments::at('2027-07-12 23:59')));
        self::assertTrue($desk->isDueForPurge(Moments::at('2027-07-13 00:00')));
        self::assertFalse($desk->isDueForPurge(Moments::at('2027-06-13 23:00'), 1));
        self::assertTrue($desk->isDueForPurge(Moments::at('2027-06-14'), 1));
        self::assertTrue($desk->isDueForPurge(Moments::at('2027-06-13'), 0));
        self::assertFalse($desk->isDueForPurge(Moments::at('2027-06-12'), 0));
    }

    public function testThePurgeComesZeroOrMoreDaysAfter(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('the purge comes 0 or more days after the event ends'));

        $this->desk()->isDueForPurge(Moments::at('2027-07-13'), -1);
    }

    public function testThePurgeDropsEveryRequestAndKeepsTheCoverage(): void
    {
        $desk = $this->desk(new AccreditationPolicy(minProofs: 2))
            ->approve('u-1', 'r-1', Moments::at('2027-05-02'))
            ->withCoverage('u-1', 'https://www.ledevoir.com/fest', Medium::Online);
        $purged = $desk->purged();

        self::assertSame([], $purged->requests);
        self::assertSame($desk->coverage, $purged->coverage);
        self::assertSame($desk->policy, $purged->policy);
        self::assertSame(1, $purged->badgesIssued);
        self::assertSame([$desk->event, $desk->endsOn], [$purged->event, $purged->endsOn]);
    }

    public function testAPolicyChangesForTheRequestsToCome(): void
    {
        $policy = new AccreditationPolicy([Role::Audio]);
        $desk = $this->desk()->withPolicy($policy);

        self::assertSame($policy, $desk->policy);
        self::assertCount(2, $desk->requests);
    }

    public function testTheEventIsRescheduled(): void
    {
        $desk = $this->desk()->rescheduled(Moments::at('2027-06-20 23:30'));

        self::assertSame('2027-06-20 00:00:00 UTC', $desk->endsOn->format('Y-m-d H:i:s T'));
        self::assertCount(2, $desk->requests);
    }

    public function testEveryChangeKeepsTheRestOfTheDesk(): void
    {
        $desk = $this->desk()
            ->approve('u-1', 'r-1', Moments::at('2027-05-02'))
            ->withCoverage('u-1', 'https://www.ledevoir.com/fest', Medium::Online);

        foreach ([
            $desk->withPolicy($desk->policy),
            $desk->rescheduled($desk->endsOn),
            $desk->withoutRequest('u-9'),
            $desk->withoutCoverage('https://none.example/'),
        ] as $changed) {
            self::assertEquals($desk, $changed);
        }

        foreach ([
            $desk->refuse('u-2', 'r-1', Reason::Duplicate, Moments::at('2027-05-03')),
            $desk->cancel('u-2', Moments::at('2027-05-03')),
            $desk->withdraw('u-1', 'r-1', Reason::Duplicate, Moments::at('2027-05-03')),
        ] as $changed) {
            self::assertSame([$desk->event, $desk->policy, $desk->coverage, $desk->badgesIssued], [$changed->event, $changed->policy, $changed->coverage, $changed->badgesIssued]);
            self::assertEquals($desk->endsOn, $changed->endsOn);
        }
    }

    public function testApplicantsAreUnique(): void
    {
        $request = AccreditationRequest::submitted('u-1', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [], Moments::at('2027-05-01'));

        $this->expectExceptionObject(InvalidAccreditation::at('requests', '"u-1" is there twice'));

        PressDesk::of('fest', Moments::at('2027-06-13'), requests: [$request, $request]);
    }

    public function testABadgeIsHeldOnce(): void
    {
        $approved = static fn (string $applicant): AccreditationRequest => AccreditationRequest::of($applicant, 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [], 1, [
            Step::of(Status::Pending, Moments::at('2027-05-01')),
            Step::of(Status::Approved, Moments::at('2027-05-02'), 'r-1'),
        ]);
        $pending = AccreditationRequest::submitted('u-0', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [], Moments::at('2027-05-01'));

        self::assertCount(2, PressDesk::of('fest', Moments::at('2027-06-13'), requests: [$pending, $approved('u-1')], badgesIssued: 1)->requests);

        try {
            PressDesk::of('fest', Moments::at('2027-06-13'), requests: [$pending, $approved('u-1')]);
            self::fail('A badge that was not issued was taken.');
        } catch (InvalidAccreditation $invalidAccreditation) {
            self::assertSame(['requests[1]', 'its badge 1 was not issued'], [$invalidAccreditation->path, $invalidAccreditation->reason]);
        }

        $this->expectExceptionObject(InvalidAccreditation::at('requests[2]', 'its badge 1 is held twice'));

        PressDesk::of('fest', Moments::at('2027-06-13'), requests: [$pending, $approved('u-1'), $approved('u-2')], badgesIssued: 1);
    }

    public function testTheBadgesIssuedAreNotNegative(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::at('badgesIssued', 'it is 0 or more'));

        PressDesk::of('fest', Moments::at('2027-06-13'), badgesIssued: -1);
    }

    public function testCoverageLinksAreUnique(): void
    {
        $piece = Coverage::of('Le Devoir', 'https://www.ledevoir.com/fest', Medium::Online);

        $this->expectExceptionObject(InvalidAccreditation::at('coverage', '"https://www.ledevoir.com/fest" is there twice'));

        PressDesk::of('fest', Moments::at('2027-06-13'), coverage: [$piece, $piece]);
    }

    public function testADeskHoldsAtMostItsLimits(): void
    {
        $requests = array_map(static fn (int $index): AccreditationRequest => AccreditationRequest::submitted('u'.$index, 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [], Moments::at('2027-05-01')), range(1, PressDesk::MAX_REQUESTS));
        $coverage = array_map(static fn (int $index): Coverage => Coverage::of('Le Devoir', 'https://example.com/'.$index, Medium::Online), range(1, PressDesk::MAX_COVERAGE));
        $desk = PressDesk::of('fest', Moments::at('2027-06-13'), new AccreditationPolicy(minProofs: 0), $requests, $coverage);

        try {
            $desk->submit('u-extra', 'Ana', 'Le Devoir', Role::Reporter, [Medium::Online], [], Moments::at('2027-05-01'));
            self::fail('A request past the limit was taken.');
        } catch (InvalidAccreditation $invalidAccreditation) {
            self::assertSame(['requests', 'more than 2000'], [$invalidAccreditation->path, $invalidAccreditation->reason]);
        }

        $this->expectExceptionObject(InvalidAccreditation::at('coverage', 'more than 2000'));

        PressDesk::of('fest', Moments::at('2027-06-13'), coverage: [...$coverage, Coverage::of('Le Devoir', 'https://example.com/extra', Medium::Online)]);
    }

    public function testACoverageNamesItsOutletAndAPublicLink(): void
    {
        $piece = Coverage::of(' Le  Devoir ', 'https://WWW.ledevoir.com/fest', Medium::Television);

        self::assertSame(['Le Devoir', 'https://www.ledevoir.com/fest', Medium::Television], [$piece->outlet, $piece->url, $piece->medium]);

        try {
            Coverage::of('Le Devoir', 'ftp://ledevoir.com/fest', Medium::Online);
            self::fail('A link that is not on the web was taken.');
        } catch (InvalidAccreditation $invalidAccreditation) {
            self::assertStringStartsWith('a coverage link is not a public web address: ', $invalidAccreditation->reason);
        }

        $this->expectExceptionObject(InvalidAccreditation::because('an outlet is empty'));

        Coverage::of(' ', 'https://www.ledevoir.com/fest', Medium::Online);
    }

    private function desk(AccreditationPolicy $policy = new AccreditationPolicy()): PressDesk
    {
        return PressDesk::of('summer-fest', Moments::at('2027-06-13'), $policy)
            ->submit('u-1', 'Ana Silva', 'Le Devoir', Role::Photographer, [Medium::Online, Medium::Print], ['https://www.ledevoir.com/1', 'https://www.ledevoir.com/2'], Moments::at('2027-05-01 10:00'))
            ->submit('u-2', 'Bo Tremblay', 'Le Blogue', Role::Reporter, [Medium::Online], ['https://bo.example/1', 'https://bo.example/2'], Moments::at('2027-05-01 11:00'));
    }
}
