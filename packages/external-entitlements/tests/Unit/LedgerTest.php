<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit;

use DateTimeImmutable;
use Generator;
use Phil\ExternalEntitlements\Change;
use Phil\ExternalEntitlements\ChangeKind;
use Phil\ExternalEntitlements\Entitlement;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\SourceUnavailable;
use Phil\ExternalEntitlements\FeatureMap;
use Phil\ExternalEntitlements\InMemoryEntitlementStore;
use Phil\ExternalEntitlements\Ledger;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\MembershipStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Ledger::class)]
#[CoversClass(Change::class)]
#[CoversClass(ChangeKind::class)]
#[CoversClass(InMemoryEntitlementStore::class)]
final class LedgerTest extends TestCase
{
    private const string NOW = '2026-12-10T12:00:00Z';

    private InMemoryEntitlementStore $store;

    private Ledger $ledger;

    protected function setUp(): void
    {
        $this->store = new InMemoryEntitlementStore();
        $this->ledger = new Ledger(
            $this->store,
            FeatureMap::of('patreon', ['101' => ['early-access'], '202' => ['credits']], ['supporter']),
            FeatureMap::of('ko-fi', [], ['supporter']),
        );
    }

    public function testAnActiveMemberIsGrantedTheFeaturesOfTheirLevelsUntilTheNextCharge(): void
    {
        $changes = $this->apply(MembershipStatus::Active, ['101'], '2027-01-01T00:00:00Z');

        self::assertSame(['early-access' => ChangeKind::Granted, 'supporter' => ChangeKind::Granted], $this->kinds($changes));
        self::assertNull($changes[0]->before);
        self::assertSame(self::NOW, $changes[0]->after->start->format('Y-m-d\TH:i:s\Z'));
        self::assertSame('2027-01-01T00:00:00+00:00', $changes[0]->after->end?->format(\DATE_ATOM));
        self::assertSame(['early-access', 'supporter'], $this->ledger->features('patreon', 'm', $this->at(self::NOW)));
        self::assertTrue($this->ledger->has('patreon', 'm', 'early-access', $this->at('2026-12-31T23:59:59Z')));
        self::assertFalse($this->ledger->has('patreon', 'm', 'early-access', $this->at('2027-01-01T00:00:00Z')));
        self::assertFalse($this->ledger->has('patreon', 'm', 'credits', $this->at(self::NOW)));
        self::assertFalse($this->ledger->has('patreon', 'other', 'supporter', $this->at(self::NOW)));
    }

    public function testTheSameMembershipTwiceChangesNothing(): void
    {
        $this->apply(MembershipStatus::Active, ['101'], '2027-01-01T00:00:00Z');

        self::assertSame([], $this->apply(MembershipStatus::Active, ['101'], '2027-01-01T00:00:00Z'));
        self::assertSame([], $this->apply(MembershipStatus::Active, ['101'], '2027-01-01T00:00:00-00:00', '2026-12-20T00:00:00Z'));
    }

    public function testARenewalExtendsAndKeepsTheStart(): void
    {
        $this->apply(MembershipStatus::Active, [], '2027-01-01T00:00:00Z');
        $changes = $this->apply(MembershipStatus::Active, [], '2027-02-01T00:00:00Z', '2026-12-31T00:00:00Z');

        self::assertSame(['supporter' => ChangeKind::Extended], $this->kinds($changes));
        self::assertSame('2027-01-01T00:00:00+00:00', $changes[0]->before?->end?->format(\DATE_ATOM));
        self::assertSame('2027-02-01T00:00:00+00:00', $changes[0]->after->end?->format(\DATE_ATOM));
        self::assertSame(self::NOW, $changes[0]->after->start->format('Y-m-d\TH:i:s\Z'));
    }

    public function testAnActiveMemberWithoutAChargeDateHoldsWithoutAnEnd(): void
    {
        $this->apply(MembershipStatus::Active, [], '2027-01-01T00:00:00Z');
        $changes = $this->apply(MembershipStatus::Active, [], null);

        self::assertSame(['supporter' => ChangeKind::Extended], $this->kinds($changes));
        self::assertNull($changes[0]->after->end);
        self::assertSame([], $this->apply(MembershipStatus::Active, [], null));
    }

    public function testAnEarlierChargeDateShortens(): void
    {
        $this->apply(MembershipStatus::Active, [], null);
        self::assertSame(['supporter' => ChangeKind::Shortened], $this->kinds($this->apply(MembershipStatus::Active, [], '2027-01-01T00:00:00Z')));
        self::assertSame(['supporter' => ChangeKind::Shortened], $this->kinds($this->apply(MembershipStatus::Active, [], '2026-12-20T00:00:00Z')));
    }

    public function testAChargeDateAlreadyPastLeavesAnActiveMemberWithoutAnEnd(): void
    {
        $changes = $this->apply(MembershipStatus::Active, [], self::NOW);

        self::assertSame(['supporter' => ChangeKind::Granted], $this->kinds($changes));
        self::assertNull($changes[0]->after->end);
    }

    public function testChangingLevelEndsTheOldFeaturesAndGrantsTheNew(): void
    {
        $this->apply(MembershipStatus::Active, ['101'], null);
        $changes = $this->apply(MembershipStatus::Active, ['202'], null, '2026-12-15T00:00:00Z');

        self::assertSame(['early-access' => ChangeKind::Ended, 'credits' => ChangeKind::Granted], $this->kinds($changes));
        self::assertSame('2026-12-15T00:00:00+00:00', $changes[0]->after->end?->format(\DATE_ATOM));
        self::assertSame(['credits', 'supporter'], $this->ledger->features('patreon', 'm', $this->at('2026-12-15T00:00:00Z')));
    }

    public function testACancelledMemberKeepsEveryFeatureUntilTheEndOfThePaidPeriod(): void
    {
        $this->apply(MembershipStatus::Active, ['101'], null);
        // Patreon may stop listing the tiers of a former patron: the features held stay to the end of the period.
        $changes = $this->apply(MembershipStatus::Cancelled, [], '2027-01-01T00:00:00Z');

        self::assertSame(['early-access' => ChangeKind::Shortened, 'supporter' => ChangeKind::Shortened], $this->kinds($changes));
        self::assertTrue($this->ledger->has('patreon', 'm', 'early-access', $this->at('2026-12-31T23:59:59Z')));
        self::assertSame([], $this->ledger->features('patreon', 'm', $this->at('2027-01-01T00:00:00Z')));
    }

    public function testALevelChangedAtAPaymentKeepsTheFormerUntilTheEndItWasPaidUntil(): void
    {
        $this->apply(MembershipStatus::Cancelled, ['101'], '2027-01-01T00:00:00Z');
        $changes = $this->apply(MembershipStatus::Cancelled, ['202'], '2027-01-15T00:00:00Z', '2026-12-15T00:00:00Z');

        self::assertSame(['supporter' => ChangeKind::Extended, 'credits' => ChangeKind::Granted], $this->kinds($changes));
        self::assertSame(['credits', 'early-access', 'supporter'], $this->ledger->features('patreon', 'm', $this->at('2026-12-31T23:59:59Z')));
        self::assertSame(['credits', 'supporter'], $this->ledger->features('patreon', 'm', $this->at('2027-01-01T00:00:00Z')));
    }

    public function testAnOlderPaymentOfAnotherLevelNeverShortensTheFormer(): void
    {
        $this->apply(MembershipStatus::Cancelled, ['101'], '2027-01-15T00:00:00Z');

        $changes = $this->apply(MembershipStatus::Cancelled, ['202'], '2027-01-01T00:00:00Z');

        self::assertArrayNotHasKey('early-access', $this->kinds($changes));
        self::assertTrue($this->ledger->has('patreon', 'm', 'early-access', $this->at('2027-01-14T23:59:59Z')));
        self::assertFalse($this->ledger->has('patreon', 'm', 'credits', $this->at('2027-01-01T00:00:00Z')));
    }

    /**
     * Ko-fi posts a webhook again until it is answered: the payment of a month may come after that of the next one.
     */
    public function testAnOlderPaymentNeverShortensThePeriodAlreadyPaid(): void
    {
        $this->apply(MembershipStatus::Cancelled, ['101'], '2027-01-15T00:00:00Z');

        self::assertSame([], $this->apply(MembershipStatus::Cancelled, ['101'], '2026-12-15T00:00:00Z'));
        self::assertSame([], $this->apply(MembershipStatus::Lapsed, ['101'], '2026-12-01T00:00:00Z'), 'a month already over');
        self::assertTrue($this->ledger->has('patreon', 'm', 'early-access', $this->at('2027-01-14T23:59:59Z')));
        self::assertFalse($this->ledger->has('patreon', 'm', 'early-access', $this->at('2027-01-15T00:00:00Z')));

        // A refund ends it all the same.
        self::assertCount(2, $this->apply(MembershipStatus::Revoked, ['101'], '2027-01-15T00:00:00Z'));
    }

    public function testALapsedMemberKeepsThePeriodPaidFor(): void
    {
        $this->apply(MembershipStatus::Active, ['101'], '2026-12-31T00:00:00Z');

        self::assertSame([], $this->apply(MembershipStatus::Lapsed, ['101'], '2026-12-31T00:00:00Z'));
        self::assertTrue($this->ledger->has('patreon', 'm', 'early-access', $this->at('2026-12-30T00:00:00Z')));
    }

    public function testAPaidPeriodAlreadyOverEndsNow(): void
    {
        $this->apply(MembershipStatus::Active, ['101'], null);
        $changes = $this->apply(MembershipStatus::Lapsed, ['101'], '2026-12-01T00:00:00Z');

        self::assertSame(['early-access' => ChangeKind::Ended, 'supporter' => ChangeKind::Ended], $this->kinds($changes));
        self::assertSame(self::NOW, $changes[0]->after->end?->format('Y-m-d\TH:i:s\Z'));
    }

    public function testWithoutAPaidPeriodAnOpenEntitlementEndsAndADatedOneRunsToItsEnd(): void
    {
        $this->apply(MembershipStatus::Active, ['101'], null);
        self::assertSame(['early-access' => ChangeKind::Ended, 'supporter' => ChangeKind::Ended], $this->kinds($this->apply(MembershipStatus::Cancelled, ['101'], null)));

        $this->apply(MembershipStatus::Active, ['202'], '2027-01-01T00:00:00Z');
        self::assertSame([], $this->apply(MembershipStatus::Cancelled, ['202'], null));
        self::assertTrue($this->ledger->has('patreon', 'm', 'credits', $this->at('2026-12-31T00:00:00Z')));
    }

    public function testACancellationReadFirstGrantsThePeriodPaidFor(): void
    {
        $changes = $this->apply(MembershipStatus::Cancelled, ['101'], '2027-01-01T00:00:00Z');

        self::assertSame(['early-access' => ChangeKind::Granted, 'supporter' => ChangeKind::Granted], $this->kinds($changes));
        self::assertSame('2027-01-01T00:00:00+00:00', $changes[0]->after->end?->format(\DATE_ATOM));
        self::assertSame([], $this->apply(MembershipStatus::Cancelled, ['101'], null, '2027-01-02T00:00:00Z'));
        self::assertSame([], $this->apply(MembershipStatus::Cancelled, ['202'], null));
    }

    public function testAPaidPeriodNeverGrantsWhatAnEndedEntitlementHeld(): void
    {
        $this->apply(MembershipStatus::Active, [], null);
        $this->apply(MembershipStatus::Revoked, [], null);

        self::assertSame([], $this->apply(MembershipStatus::Cancelled, [], null, '2026-12-11T00:00:00Z'));
    }

    public function testARevokedPaymentEndsEverythingNow(): void
    {
        $this->apply(MembershipStatus::Active, ['101'], '2027-01-01T00:00:00Z');
        $changes = $this->apply(MembershipStatus::Revoked, ['101'], '2027-01-01T00:00:00Z');

        self::assertSame(['early-access' => ChangeKind::Ended, 'supporter' => ChangeKind::Ended], $this->kinds($changes));
        self::assertSame([], $this->ledger->features('patreon', 'm', $this->at(self::NOW)));
        self::assertSame([], $this->apply(MembershipStatus::None, ['101'], null));
    }

    public function testAMemberWhoComesBackIsGrantedAgainFromNow(): void
    {
        $this->apply(MembershipStatus::Active, [], null, '2026-11-01T00:00:00Z');
        $this->apply(MembershipStatus::Revoked, [], null, '2026-11-02T00:00:00Z');
        $changes = $this->apply(MembershipStatus::Active, [], null);

        self::assertSame(['supporter' => ChangeKind::Granted], $this->kinds($changes));
        self::assertSame('2026-11-02T00:00:00+00:00', $changes[0]->before?->end?->format(\DATE_ATOM));
        self::assertSame(self::NOW, $changes[0]->after->start->format('Y-m-d\TH:i:s\Z'));
    }

    public function testAMembershipOfASourceWithoutAMapIsRefused(): void
    {
        $this->expectExceptionObject(InvalidEntitlement::because('no feature map is for "github"'));

        $this->ledger->apply(Membership::of('github', 'm', MembershipStatus::Active), $this->at(self::NOW));
    }

    public function testTwoMapsForOneSourceAreRefused(): void
    {
        $this->expectExceptionObject(InvalidEntitlement::because('two feature maps are for "patreon"'));

        new Ledger($this->store, FeatureMap::of('patreon'), FeatureMap::of('ko-fi'), FeatureMap::of('patreon'));
    }

    public function testARereadingAppliesEachMemberAndEndsTheOpenEntitlementsOfTheMissing(): void
    {
        $now = $this->at(self::NOW);
        $this->ledger->apply(Membership::of('patreon', 'gone-open', MembershipStatus::Active), $now);
        $this->ledger->apply(Membership::of('patreon', 'gone-dated', MembershipStatus::Active, [], $this->at('2027-01-01T00:00:00Z')), $now);
        $this->ledger->apply(Membership::of('ko-fi', 'elsewhere', MembershipStatus::Active), $now);
        $this->ledger->apply(Membership::of('patreon', 'kept', MembershipStatus::Active), $now);

        $later = $this->at('2026-12-20T00:00:00Z');
        $changes = $this->ledger->reconcile('patreon', [
            Membership::of('patreon', 'new', MembershipStatus::Active, ['202']),
            Membership::of('patreon', 'new', MembershipStatus::Active, ['101']),
            Membership::of('patreon', 'kept', MembershipStatus::Active),
        ], $later);

        self::assertSame(
            [['new', 'early-access', ChangeKind::Granted], ['new', 'supporter', ChangeKind::Granted], ['gone-open', 'supporter', ChangeKind::Ended]],
            array_map(static fn (Change $change): array => [$change->after->memberId, $change->after->feature, $change->kind], $changes),
        );
        self::assertTrue($this->ledger->has('patreon', 'gone-dated', 'supporter', $later));
        self::assertTrue($this->ledger->has('ko-fi', 'elsewhere', 'supporter', $later));
        self::assertTrue($this->ledger->has('patreon', 'kept', 'supporter', $later));
        self::assertSame(['gone-open', 'gone-dated', 'kept', 'new'], $this->store->members('patreon'));
    }

    public function testARereadingWithAMembershipOfAnotherSourceAppliesNothing(): void
    {
        $now = $this->at(self::NOW);
        $this->ledger->apply(Membership::of('patreon', 'held', MembershipStatus::Active), $now);

        try {
            $this->ledger->reconcile('patreon', [
                Membership::of('patreon', 'new', MembershipStatus::Active),
                Membership::of('ko-fi', 'k', MembershipStatus::Active),
            ], $now);
            self::fail('A membership of another source was taken.');
        } catch (InvalidEntitlement $invalidEntitlement) {
            self::assertSame('The entitlement is invalid: a membership from "ko-fi" is in the listing of "patreon".', $invalidEntitlement->getMessage());
        }

        self::assertSame(['held'], $this->store->members('patreon'));
        self::assertTrue($this->ledger->has('patreon', 'held', 'supporter', $now));
    }

    public function testARereadingThatFailsHalfwayEndsNothing(): void
    {
        $now = $this->at(self::NOW);
        $this->ledger->apply(Membership::of('patreon', 'held', MembershipStatus::Active), $now);

        $listing = static function (): Generator {
            yield Membership::of('patreon', 'new', MembershipStatus::Active);

            throw SourceUnavailable::because('patreon', 'Patreon answered 503');
        };

        try {
            $this->ledger->reconcile('patreon', $listing(), $now);
            self::fail('A failed listing was applied.');
        } catch (SourceUnavailable) {
        }

        self::assertSame(['held'], $this->store->members('patreon'));
        self::assertTrue($this->ledger->has('patreon', 'held', 'supporter', $now));
    }

    public function testAnEmptyRereadingOfAnEmptyStoreChangesNothing(): void
    {
        self::assertSame([], $this->ledger->reconcile('patreon', [], $this->at(self::NOW)));
    }

    public function testTheStoreKeepsOneEntitlementPerFeatureAndListsMembersAsStrings(): void
    {
        $start = $this->at(self::NOW);
        $this->store->save(Entitlement::of('patreon', '123', 'f', $start));
        $this->store->save(Entitlement::of('patreon', '123', 'f', $start, $start));

        self::assertSame(['123'], $this->store->members('patreon'));
        self::assertCount(1, $this->store->forMember('patreon', '123'));
        self::assertNotNull($this->store->forMember('patreon', '123')[0]->end);
        self::assertSame([], $this->store->forMember('patreon', 'other'));
        self::assertSame([], $this->store->members('ko-fi'));
    }

    /**
     * @param list<string> $levels
     *
     * @return list<Change>
     */
    private function apply(MembershipStatus $status, array $levels, ?string $paidThrough, string $now = self::NOW): array
    {
        return $this->ledger->apply(
            Membership::of('patreon', 'm', $status, $levels, null === $paidThrough ? null : $this->at($paidThrough)),
            $this->at($now),
        );
    }

    /**
     * @param list<Change> $changes
     *
     * @return array<string, ChangeKind>
     */
    private function kinds(array $changes): array
    {
        $kinds = [];

        foreach ($changes as $change) {
            $kinds[$change->after->feature] = $change->kind;
        }

        return $kinds;
    }

    private function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment);
    }
}
