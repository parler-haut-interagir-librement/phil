<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts\Tests\Unit;

use DateTimeImmutable;
use Override;
use Phil\DelegatedAccounts\ActingChain;
use Phil\DelegatedAccounts\Contract\DelegationStore;
use Phil\DelegatedAccounts\Contract\Minors;
use Phil\DelegatedAccounts\Contract\SwitchListener;
use Phil\DelegatedAccounts\DelegatedAccounts;
use Phil\DelegatedAccounts\Delegation;
use Phil\DelegatedAccounts\DelegationKind;
use Phil\DelegatedAccounts\Exception\DelegationRefused;
use Phil\DelegatedAccounts\Exception\InvalidDelegation;
use Phil\DelegatedAccounts\Exception\SwitchRefused;
use Phil\DelegatedAccounts\InMemoryActingStore;
use Phil\DelegatedAccounts\InMemoryDelegationStore;
use Phil\DelegatedAccounts\NoMinors;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(DelegatedAccounts::class)]
#[CoversClass(ActingChain::class)]
#[CoversClass(InMemoryActingStore::class)]
#[CoversClass(InMemoryDelegationStore::class)]
#[CoversClass(NoMinors::class)]
#[CoversClass(DelegationRefused::class)]
#[CoversClass(SwitchRefused::class)]
final class DelegatedAccountsTest extends TestCase
{
    private InMemoryDelegationStore $store;

    private InMemoryActingStore $sessions;

    /** @var array<string, ?bool> */
    private array $minors = [];

    /** @var list<array{string, string, string}> */
    private array $switches = [];

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryDelegationStore();
        $this->sessions = new InMemoryActingStore();
    }

    public function testAnAssistantActsWithinTheExactRightsGranted(): void
    {
        $accounts = $this->accounts();
        $accounts->grant($this->assistant('d1', 'camille', 'desk', ['checkin.scan', 'tickets.sell'], '16:00', '18:00'), ['checkin.scan', 'tickets.sell', 'payment']);

        self::assertTrue($accounts->allows('camille', 'desk', $this->at('17:00')));
        self::assertTrue($accounts->may('camille', 'desk', 'tickets.sell', $this->at('17:00')));
        self::assertFalse($accounts->may('camille', 'desk', 'tickets.*', $this->at('17:00')));
        self::assertFalse($accounts->may('camille', 'desk', 'payment', $this->at('17:00')));
        self::assertFalse($accounts->may('camille', 'desk', 'tickets.sell', $this->at('18:00')));
        self::assertFalse($accounts->allows('camille', 'desk', $this->at('18:00')));
        self::assertFalse($accounts->allows('desk', 'camille', $this->at('17:00')));
        self::assertFalse($accounts->allows('camille', 'other', $this->at('17:00')));
        self::assertSame(['checkin.scan', 'tickets.sell'], $accounts->rightsOf('camille', 'desk', $this->at('17:00')));
        self::assertSame([], $accounts->rightsOf('camille', 'desk', $this->at('19:00')));
    }

    public function testTheRightsOfEveryHoldingDelegationAreJoined(): void
    {
        $accounts = $this->accounts();
        $accounts->grant($this->assistant('d1', 'camille', 'desk', ['tickets.sell'], '16:00', '18:00'), ['tickets.sell', 'checkin.scan']);
        $accounts->grant($this->assistant('d2', 'camille', 'desk', ['checkin.scan'], '17:00', '20:00'), ['tickets.sell', 'checkin.scan']);

        self::assertSame(['checkin.scan', 'tickets.sell'], $accounts->rightsOf('camille', 'desk', $this->at('17:30')));
        self::assertTrue($accounts->may('camille', 'desk', 'checkin.scan', $this->at('17:30')));
    }

    public function testADelegationNamingAContextHoldsOnlyInThatContext(): void
    {
        $accounts = $this->accounts();
        $accounts->grant($this->assistant('d1', 'camille', 'member-a', ['profile.view'], '16:00', null, 'org-a'), ['profile.view']);

        self::assertTrue($accounts->may('camille', 'member-a', 'profile.view', $this->at('17:00'), 'org-a'));
        self::assertFalse($accounts->may('camille', 'member-a', 'profile.view', $this->at('17:00'), 'org-b'));
        self::assertFalse($accounts->may('camille', 'member-a', 'profile.view', $this->at('17:00')));
        self::assertFalse($accounts->may('camille', 'member-b', 'profile.view', $this->at('17:00'), 'org-a'));

        $accounts->grant($this->assistant('d2', 'camille', 'member-c', ['profile.view'], '16:00', null), ['profile.view']);
        self::assertTrue($accounts->may('camille', 'member-c', 'profile.view', $this->at('17:00'), 'org-b'));
    }

    public function testAGrantorDelegatesOnlyWhatTheyHoldAndIsToldWhatIsMissing(): void
    {
        try {
            $this->accounts()->grant($this->assistant('d1', 'camille', 'desk', ['refunds.issue', 'tickets.sell', 'checkin.scan'], '16:00', null), ['tickets.sell']);
            self::fail('A right the grantor lacks was delegated.');
        } catch (DelegationRefused $delegationRefused) {
            self::assertSame(['checkin.scan', 'refunds.issue'], $delegationRefused->missingRights);
            self::assertSame('The delegation is refused: the grantor does not hold checkin.scan, refunds.issue.', $delegationRefused->getMessage());
        }

        self::assertNull($this->store->get('d1'));
    }

    public function testPayingAndErasingAreWithheldUnlessAskedFor(): void
    {
        $accounts = $this->accounts();

        self::assertSame(['orders.view'], $accounts->defaultRights(['payment', 'orders.view', 'identity.sign-in', 'account.erase']));

        try {
            $accounts->grant($this->assistant('d1', 'camille', 'desk', ['payment'], '16:00', null), ['payment']);
            self::fail('A withheld right was delegated without being asked for.');
        } catch (DelegationRefused $delegationRefused) {
            self::assertSame('The delegation is refused: account.erase, identity.sign-in, payment are granted only when asked for.', $delegationRefused->getMessage());
            self::assertSame([], $delegationRefused->missingRights);
        }

        $accounts->grant($this->assistant('d1', 'camille', 'desk', ['payment'], '16:00', null), ['payment'], allowWithheldRights: true);
        self::assertTrue($accounts->may('camille', 'desk', 'payment', $this->at('17:00')));
    }

    public function testTheWithheldRightsAreTheApplicationsToChoose(): void
    {
        $accounts = new DelegatedAccounts($this->store, $this->sessions, withheldRights: ['refunds.issue']);

        self::assertSame(['payment'], $accounts->defaultRights(['refunds.issue', 'payment']));
        $accounts->grant($this->assistant('d1', 'camille', 'desk', ['payment'], '16:00', null), ['payment']);

        $this->expectException(DelegationRefused::class);
        $accounts->grant($this->assistant('d2', 'camille', 'desk', ['refunds.issue'], '16:00', null), ['refunds.issue']);
    }

    public function testADelegationWithoutARightIsRefused(): void
    {
        try {
            $this->accounts()->grant($this->assistant('d1', 'accomplice', 'victim', [], '16:00', null), []);
            self::fail('A delegation without a right was granted by someone who holds none.');
        } catch (DelegationRefused $delegationRefused) {
            self::assertSame('The delegation is refused: it names no right.', $delegationRefused->getMessage());
        }

        self::assertNull($this->store->get('d1'));
    }

    public function testADelegationAlreadyKeptWithoutARightNoLongerHolds(): void
    {
        $this->store->save($this->assistant('d1', 'accomplice', 'victim', [], '16:00', null));
        $accounts = $this->accounts();

        self::assertFalse($accounts->allows('accomplice', 'victim', $this->at('17:00')));

        $this->expectExceptionObject(SwitchRefused::because('no delegation allows it at this moment'));
        $accounts->switchTo('s1', 'accomplice', 'victim', $this->at('17:00'));
    }

    public function testADelegationOfAnotherActorNeverHolds(): void
    {
        $row = $this->assistant('d1', 'Ab12', 'desk', ['tickets.sell'], '16:00', null);
        $store = self::createStub(DelegationStore::class);
        $store->method('ofActor')->willReturn([$row]);
        $accounts = new DelegatedAccounts($store, $this->sessions);

        self::assertTrue($accounts->allows('Ab12', 'desk', $this->at('17:00')));
        self::assertFalse($accounts->allows('aB12', 'desk', $this->at('17:00')));
        self::assertFalse($accounts->may('aB12', 'desk', 'tickets.sell', $this->at('17:00')));
    }

    public function testAnIdIsGrantedOnce(): void
    {
        $accounts = $this->accounts();
        $accounts->grant($this->assistant('d1', 'camille', 'desk', ['desk.open'], '16:00', null), ['desk.open']);

        $this->expectExceptionObject(InvalidDelegation::because('the id "d1" is taken'));
        $accounts->grant($this->assistant('d1', 'alex', 'desk', ['desk.open'], '16:00', null), ['desk.open']);
    }

    #[TestWith([0])]
    #[TestWith([6])]
    public function testTheChainLimitStaysWithinTheActClaimLimit(int $limit): void
    {
        $this->expectExceptionObject(InvalidDelegation::because('the chain limit must be between 1 and 5'));

        new DelegatedAccounts($this->store, $this->sessions, chainLimit: $limit);
    }

    public function testTheChainLimitReachesFive(): void
    {
        $accounts = $this->accounts(chainLimit: 5);
        $previous = 'alex';

        foreach (['a1', 'a2', 'a3', 'a4', 'a5'] as $index => $account) {
            $accounts->grant($this->assistant('d'.$index, $previous, $account, ['desk.open'], '09:00', null), ['desk.open']);
            $accounts->switchTo('s1', 'alex', $account, $this->at('10:00'));
            $previous = $account;
        }

        self::assertSame(['a1', 'a2', 'a3', 'a4', 'a5'], $accounts->actingFor('alex', 's1'));
    }

    public function testByDefaultASessionActsThroughOneAccountAndNobodyIsTold(): void
    {
        $accounts = new DelegatedAccounts($this->store, $this->sessions);
        $this->store->save($this->assistant('d1', 'alex', 'org-a', ['desk.open'], '09:00', '12:00'));
        $this->store->save($this->assistant('d2', 'org-a', 'member', ['desk.open'], '09:00', null));

        $accounts->switchTo('s1', 'alex', 'org-a', $this->at('10:00'));
        self::assertSame([], $accounts->switchBack('s1', 'alex')->accounts);
        $accounts->switchTo('s1', 'alex', 'org-a', $this->at('10:00'));
        self::assertSame('alex', $accounts->actingAs('s1', 'alex', $this->at('12:00')));

        $this->store->save($this->assistant('d3', 'alex', 'org-b', ['desk.open'], '09:00', null));
        $accounts->switchTo('s1', 'alex', 'org-b', $this->at('12:00'));

        $this->expectExceptionObject(SwitchRefused::because('a session acts through 1 account(s) at most'));
        $accounts->switchTo('s1', 'alex', 'member', $this->at('12:00'));
    }

    public function testAGuardianManagesOnlyAMinorsAccount(): void
    {
        $accounts = $this->accounts();
        $this->minors = ['child' => true, 'adult' => false, 'unknown' => null];

        $accounts->grant($this->guardian('g1', 'parent', 'child'), ['profile.edit']);
        self::assertTrue($accounts->may('parent', 'child', 'profile.edit', $this->at('17:00')));

        foreach (['adult', 'unknown'] as $subject) {
            try {
                $accounts->grant($this->guardian('g-'.$subject, 'parent', $subject), ['profile.edit']);
                self::fail("A guardian was given an account that is not known to be a minor's.");
            } catch (DelegationRefused $refused) {
                self::assertSame('The delegation is refused: a guardian manages only the account of a minor.', $refused->getMessage());
            }
        }
    }

    public function testAGuardianStopsActingTheDayTheChildComesOfAge(): void
    {
        $accounts = $this->accounts();
        $this->minors = ['child' => true];
        $accounts->grant($this->guardian('g1', 'parent', 'child'), ['profile.edit']);
        $accounts->grant($this->guardian('g2', 'other-parent', 'child'), ['profile.edit']);
        $accounts->grant($this->assistant('a1', 'tutor', 'child', ['profile.edit'], '09:00', null), ['profile.edit']);

        self::assertSame([], $accounts->handOver('child', $this->at('17:00')));

        $this->minors = ['child' => false];
        self::assertFalse($accounts->allows('parent', 'child', $this->at('17:00')));

        $ended = $accounts->handOver('child', $this->at('17:00'));
        self::assertSame(['g1', 'g2'], array_map(static fn (Delegation $delegation): string => $delegation->id, $ended));
        self::assertSame('child', $ended[0]->revokedBy);
        self::assertEquals($this->at('17:00'), $this->store->get('g1')?->revokedAt);
        self::assertTrue($accounts->allows('tutor', 'child', $this->at('17:00')));
        self::assertSame([], $accounts->handOver('child', $this->at('18:00')));
    }

    public function testAnUnknownAgeHandsNothingOver(): void
    {
        $accounts = $this->accounts();
        $this->minors = ['child' => true];
        $accounts->grant($this->guardian('g1', 'parent', 'child'), ['profile.edit']);
        $this->minors = ['child' => null];

        self::assertSame([], $accounts->handOver('child', $this->at('17:00')));
        self::assertNull($this->store->get('g1')?->revokedAt);
    }

    public function testAHandOverLeavesExpiredDelegationsAsTheyWere(): void
    {
        $accounts = $this->accounts();
        $this->minors = ['child' => true];
        $accounts->grant(Delegation::until('g1', DelegationKind::Guardian, 'parent', 'child', ['desk.open'], $this->at('08:00'), $this->at('12:00'), 'parent', $this->at('08:00')), ['desk.open']);
        $accounts->grant(Delegation::until('g2', DelegationKind::Guardian, 'parent', 'child', ['desk.open'], $this->at('08:00'), $this->at('18:00'), 'parent', $this->at('08:00')), ['desk.open']);

        $this->minors = ['child' => false];

        self::assertSame(['g2'], array_map(static fn (Delegation $delegation): string => $delegation->id, $accounts->handOver('child', $this->at('17:00'))));
        self::assertNull($this->store->get('g1')?->revokedAt);
    }

    public function testNoMinorsLetsNoGuardianAct(): void
    {
        $accounts = new DelegatedAccounts($this->store, $this->sessions);
        $this->store->save($this->guardian('g1', 'parent', 'child'));

        self::assertFalse($accounts->allows('parent', 'child', $this->at('17:00')));
        self::assertNull(new NoMinors()->isMinor('child', $this->at('17:00')));
    }

    public function testARevocationCountsAtTheNextCall(): void
    {
        $accounts = $this->accounts();
        $accounts->grant($this->assistant('d1', 'camille', 'desk', ['tickets.sell'], '16:00', null), ['tickets.sell']);

        $revoked = $accounts->revoke('d1', 'manager', $this->at('17:00'));

        self::assertSame('manager', $revoked->revokedBy);
        self::assertSame($revoked, $this->store->get('d1'));
        self::assertTrue($accounts->allows('camille', 'desk', $this->at('16:59')));
        self::assertFalse($accounts->allows('camille', 'desk', $this->at('17:00')));
    }

    public function testAPlannedRevocationIsBroughtForward(): void
    {
        $accounts = $this->accounts();
        $accounts->grant($this->assistant('d1', 'camille', 'desk', ['tickets.sell'], '09:00', null), ['tickets.sell']);
        $accounts->revoke('d1', 'manager', $this->at('18:00'));

        self::assertSame('security', $accounts->revoke('d1', 'security', $this->at('10:00'))->revokedBy);
        self::assertTrue($accounts->allows('camille', 'desk', $this->at('09:59')));
        self::assertFalse($accounts->allows('camille', 'desk', $this->at('10:00')));
    }

    public function testAHandOverEndsAGuardianWhoseRevocationIsStillToCome(): void
    {
        $accounts = $this->accounts();
        $this->minors = ['child' => true];
        $accounts->grant($this->guardian('g1', 'parent', 'child'), ['profile.edit']);
        $accounts->revoke('g1', 'manager', $this->at('18:00'));

        $this->minors = ['child' => false];

        self::assertCount(1, $accounts->handOver('child', $this->at('17:00')));
        self::assertEquals($this->at('17:00'), $this->store->get('g1')?->revokedAt);
        self::assertSame([], $accounts->handOver('child', $this->at('17:00')));
    }

    public function testRevokingAnUnknownDelegationFails(): void
    {
        $this->expectExceptionObject(InvalidDelegation::because('no delegation has the id "nope"'));

        $this->accounts()->revoke('nope', 'manager', $this->at('17:00'));
    }

    public function testASessionSwitchesAndComesBack(): void
    {
        $accounts = $this->accounts();
        $accounts->grant($this->assistant('d1', 'alex', 'org-a', ['desk.open'], '09:00', null), ['desk.open']);

        self::assertSame([], $accounts->actingFor('alex', 's1'));
        self::assertSame('alex', $accounts->actingAs('s1', 'alex', $this->at('10:00')));

        $chain = $accounts->switchTo('s1', 'alex', 'org-a', $this->at('10:00'));

        self::assertSame(['org-a'], $chain->accounts);
        self::assertSame('alex', $chain->signedInAccountId);
        self::assertSame('s1', $chain->sessionId);
        self::assertSame(['org-a'], $accounts->actingFor('alex', 's1'));
        self::assertSame('org-a', $accounts->actingAs('s1', 'alex', $this->at('11:00')));
        self::assertSame([['s1', 'alex', 'org-a']], $this->switches);

        $back = $accounts->switchBack('s1', 'alex');

        self::assertSame([], $back->accounts);
        self::assertNull($this->sessions->load('s1'));
        self::assertSame([['s1', 'alex', 'org-a'], ['s1', 'org-a', 'alex']], $this->switches);
        self::assertSame([], $accounts->switchBack('s1', 'alex')->accounts);
        self::assertSame([['s1', 'alex', 'org-a'], ['s1', 'org-a', 'alex']], $this->switches);
    }

    public function testActingForAnswersOnlyForTheSessionsOwnAccount(): void
    {
        $accounts = $this->accounts();
        $accounts->grant($this->assistant('d1', 'alex', 'org-a', ['desk.open'], '09:00', null), ['desk.open']);
        $accounts->switchTo('s1', 'alex', 'org-a', $this->at('10:00'));

        self::assertSame([], $accounts->actingFor('alex', null));
        self::assertSame([], $accounts->actingFor('mallory', 's1'));
        self::assertSame('mallory', $accounts->actingAs('s1', 'mallory', $this->at('10:00')));
        self::assertSame([], $accounts->switchBack('s1', 'mallory')->accounts);
        self::assertSame(['org-a'], $accounts->actingFor('alex', 's1'));
    }

    public function testASwitchNeedsADelegationThatHoldsNow(): void
    {
        $accounts = $this->accounts();
        $accounts->grant($this->assistant('d1', 'alex', 'org-a', ['desk.open'], '12:00', null), ['desk.open']);

        $this->expectExceptionObject(SwitchRefused::because('no delegation allows it at this moment'));

        try {
            $accounts->switchTo('s1', 'alex', 'org-a', $this->at('11:00'));
        } finally {
            self::assertNull($this->sessions->load('s1'));
            self::assertSame([], $this->switches);
        }
    }

    public function testASessionCannotSwitchToAnAccountAlreadyInItsChain(): void
    {
        $accounts = $this->accounts(chainLimit: 3);
        $accounts->grant($this->assistant('d1', 'alex', 'org-a', ['desk.open'], '09:00', null), ['desk.open']);
        $accounts->grant($this->assistant('d2', 'org-a', 'alex', ['desk.open'], '09:00', null), ['desk.open']);
        $accounts->switchTo('s1', 'alex', 'org-a', $this->at('10:00'));

        foreach (['alex', 'org-a'] as $account) {
            try {
                $accounts->switchTo('s1', 'alex', $account, $this->at('10:00'));
                self::fail('A loop was accepted.');
            } catch (SwitchRefused $refused) {
                self::assertSame('The switch is refused: the account is already in the chain.', $refused->getMessage());
            }
        }
    }

    public function testAChainIsCheckedLinkByLinkAndBoundedByItsLimit(): void
    {
        $accounts = $this->accounts(chainLimit: 2);
        $accounts->grant($this->assistant('d1', 'alex', 'org-a', ['desk.open'], '09:00', null), ['desk.open']);
        $accounts->grant($this->assistant('d2', 'org-a', 'member', ['desk.open'], '09:00', '12:00'), ['desk.open']);
        $accounts->grant($this->assistant('d3', 'member', 'other', ['desk.open'], '09:00', null), ['desk.open']);
        $accounts->grant($this->assistant('d4', 'alex', 'member', ['desk.open'], '09:00', null), ['desk.open']);

        $accounts->switchTo('s1', 'alex', 'org-a', $this->at('10:00'));

        $chain = $accounts->switchTo('s1', 'alex', 'member', $this->at('10:00'));

        self::assertSame(['org-a', 'member'], $chain->accounts);
        self::assertSame([['alex', 'org-a'], ['org-a', 'member']], $chain->links());
        self::assertSame('member', $chain->current());

        try {
            $accounts->switchTo('s1', 'alex', 'other', $this->at('10:00'));
            self::fail('The chain went past its limit.');
        } catch (SwitchRefused $switchRefused) {
            self::assertSame('The switch is refused: a session acts through 2 account(s) at most.', $switchRefused->getMessage());
        }

        self::assertSame(['org-a'], $accounts->switchBack('s1', 'alex')->accounts);
        self::assertSame(['org-a'], $this->sessions->load('s1')?->accounts);
        self::assertSame(['s1', 'member', 'org-a'], $this->switches[2]);
    }

    public function testAChainWhoseLinkEndedFallsBackOnTheSignedInAccount(): void
    {
        $accounts = $this->accounts(chainLimit: 2);
        $accounts->grant($this->assistant('d1', 'alex', 'org-a', ['desk.open'], '09:00', null), ['desk.open']);
        $accounts->grant($this->assistant('d2', 'org-a', 'member', ['desk.open'], '09:00', '12:00'), ['desk.open']);
        $accounts->switchTo('s1', 'alex', 'org-a', $this->at('10:00'));
        $accounts->switchTo('s1', 'alex', 'member', $this->at('10:00'));

        self::assertSame('alex', $accounts->actingAs('s1', 'alex', $this->at('12:00')));
        self::assertNull($this->sessions->load('s1'));
        self::assertSame(['s1', 'member', 'alex'], $this->switches[2]);
        self::assertSame([], $accounts->actingFor('alex', 's1'));
    }

    public function testASwitchStartsFromTheAccountTheSessionActsAsNow(): void
    {
        $accounts = $this->accounts(chainLimit: 2);
        $accounts->grant($this->assistant('d1', 'alex', 'org-a', ['desk.open'], '09:00', '12:00'), ['desk.open']);
        $accounts->grant($this->assistant('d2', 'alex', 'org-b', ['desk.open'], '09:00', null), ['desk.open']);
        $accounts->switchTo('s1', 'alex', 'org-a', $this->at('10:00'));

        $chain = $accounts->switchTo('s1', 'alex', 'org-b', $this->at('13:00'));

        self::assertSame(['org-b'], $chain->accounts);
        self::assertSame(['s1', 'alex', 'org-b'], $this->switches[2]);
    }

    public function testAWithdrawnRightIsGoneWhenThePersonComesBack(): void
    {
        $accounts = $this->accounts(chainLimit: 1);
        $accounts->grant($this->assistant('d1', 'alex', 'org-a', ['members.edit'], '09:00', null), ['members.edit']);
        $accounts->grant($this->assistant('d2', 'alex', 'org-b', ['members.edit'], '09:00', null), ['members.edit']);

        $accounts->switchTo('s1', 'alex', 'org-a', $this->at('10:00'));
        $accounts->switchBack('s1', 'alex');
        $accounts->switchTo('s1', 'alex', 'org-b', $this->at('10:05'));
        $accounts->revoke('d1', 'org-a', $this->at('10:10'));
        $accounts->switchBack('s1', 'alex');

        self::assertFalse($accounts->may('alex', 'org-a', 'members.edit', $this->at('10:15')));

        $this->expectException(SwitchRefused::class);
        $accounts->switchTo('s1', 'alex', 'org-a', $this->at('10:15'));
    }

    /**
     * Before the 16:00–20:00 shift, the manager sees that Camille's access ends at 18:00; at 18:00 it is history.
     */
    public function testTheDelegationsEndingDuringAShiftAreListedSoonestFirst(): void
    {
        $accounts = $this->accounts();
        $accounts->grant($this->assistant('camille', 'camille', 'desk', ['desk.open'], '09:00', '18:00', 'front-desk'), ['desk.open']);
        $accounts->grant($this->assistant('sam', 'sam', 'desk', ['desk.open'], '09:00', '17:00', 'front-desk'), ['desk.open']);
        $accounts->grant($this->assistant('permanent', 'lee', 'desk', ['desk.open'], '09:00', null, 'front-desk'), ['desk.open']);
        $accounts->grant($this->assistant('late', 'kim', 'desk', ['desk.open'], '09:00', '21:00', 'front-desk'), ['desk.open']);
        $accounts->grant($this->assistant('bar', 'jo', 'bar', ['desk.open'], '09:00', '19:00', 'bar'), ['desk.open']);
        $accounts->grant($this->assistant('shift-end', 'max', 'desk', ['desk.open'], '09:00', '20:00', 'front-desk'), ['desk.open']);
        $accounts->grant($this->assistant('pulled', 'ari', 'desk', ['desk.open'], '09:00', null, 'front-desk'), ['desk.open']);
        $accounts->revoke('pulled', 'manager', $this->at('16:30'));

        $ids = static fn (array $delegations): array => array_map(static fn (Delegation $delegation): string => $delegation->id, $delegations);

        self::assertSame(['pulled', 'sam', 'camille'], $ids($accounts->endingDuring($this->at('16:00'), $this->at('20:00'), 'front-desk')));
        self::assertSame(['pulled', 'sam', 'camille', 'bar'], $ids($accounts->endingDuring($this->at('16:00'), $this->at('20:00'))));
        self::assertSame([], $ids($accounts->endingDuring($this->at('16:00'), $this->at('20:00'), 'kitchen')));

        self::assertSame(['sam', 'pulled'], $ids($accounts->history('desk', $this->at('17:59'))));
        self::assertSame(['camille', 'sam', 'pulled'], $ids($accounts->history('desk', $this->at('18:00'))));
    }

    public function testTheHistoryHoldsTheExpiredAndTheRevokedLatestFirst(): void
    {
        $accounts = $this->accounts();
        $accounts->grant($this->assistant('a', 'camille', 'desk', ['desk.open'], '09:00', '12:00'), ['desk.open']);
        $accounts->grant($this->assistant('b', 'sam', 'desk', ['desk.open'], '09:00', '15:00'), ['desk.open']);
        $accounts->grant($this->assistant('c', 'lee', 'desk', ['desk.open'], '09:00', null), ['desk.open']);
        $accounts->grant($this->assistant('d', 'kim', 'desk', ['desk.open'], '09:00', null), ['desk.open']);
        $accounts->grant($this->assistant('e', 'jo', 'other', ['desk.open'], '09:00', '10:00'), ['desk.open']);
        $accounts->grant(Delegation::withUnknownEnd('f', DelegationKind::Assistant, 'ari', 'desk', ['desk.open'], $this->at('09:00'), 'provider', $this->at('08:00')), ['desk.open']);
        $accounts->revoke('c', 'manager', $this->at('13:00'));

        $ids = array_map(static fn (Delegation $delegation): string => $delegation->id, $accounts->history('desk', $this->at('16:00')));

        self::assertSame(['b', 'c', 'a'], $ids);
    }

    private function accounts(int $chainLimit = 1): DelegatedAccounts
    {
        $minors = new readonly class($this) implements Minors {
            public function __construct(private DelegatedAccountsTest $test)
            {
            }

            #[Override]
            public function isMinor(string $accountId, DateTimeImmutable $at): ?bool
            {
                return $this->test->minor($accountId);
            }
        };
        $listener = new readonly class($this) implements SwitchListener {
            public function __construct(private DelegatedAccountsTest $test)
            {
            }

            #[Override]
            public function switched(string $sessionId, string $fromAccountId, string $toAccountId): void
            {
                $this->test->recordSwitch($sessionId, $fromAccountId, $toAccountId);
            }
        };

        return new DelegatedAccounts($this->store, $this->sessions, $minors, $listener, $chainLimit);
    }

    public function minor(string $accountId): ?bool
    {
        return $this->minors[$accountId] ?? null;
    }

    public function recordSwitch(string $sessionId, string $from, string $to): void
    {
        $this->switches[] = [$sessionId, $from, $to];
    }

    /**
     * @param list<string> $rights
     */
    private function assistant(string $id, string $actor, string $subject, array $rights, string $start, ?string $end, ?string $context = null): Delegation
    {
        return Delegation::until($id, DelegationKind::Assistant, $actor, $subject, $rights, $this->at($start), null === $end ? null : $this->at($end), 'manager', $this->at('08:00'), $context);
    }

    private function guardian(string $id, string $actor, string $subject): Delegation
    {
        return Delegation::until($id, DelegationKind::Guardian, $actor, $subject, ['profile.edit'], $this->at('09:00'), null, $actor, $this->at('08:00'));
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-12T'.$time.':00Z');
    }
}
