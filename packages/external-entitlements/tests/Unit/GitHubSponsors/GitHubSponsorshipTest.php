<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\GitHubSponsors;

use DateTimeImmutable;
use Phil\ExternalEntitlements\Change;
use Phil\ExternalEntitlements\ChangeKind;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\FeatureMap;
use Phil\ExternalEntitlements\GitHubSponsors\GitHubSponsorship;
use Phil\ExternalEntitlements\InMemoryEntitlementStore;
use Phil\ExternalEntitlements\Ledger;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\MembershipStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GitHubSponsorship::class)]
final class GitHubSponsorshipTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function activeActions(): iterable
    {
        yield 'created' => ['created'];
        yield 'edited' => ['edited'];
        yield 'tier changed' => ['tier_changed'];
    }

    #[DataProvider('activeActions')]
    public function testASponsorshipInForceIsActiveWithNoKnownEnd(string $action): void
    {
        $membership = GitHubSponsorship::fromJson(Sponsorships::payload($action, payload: ['effective_date' => '2027-01-01T00:00:00+00:00']));

        self::assertSame('github-sponsors', $membership?->source);
        self::assertSame('2', $membership->memberId);
        self::assertSame(MembershipStatus::Active, $membership->status);
        self::assertSame([Sponsorships::TIER], $membership->levels);
        self::assertNull($membership->paidThrough);
    }

    public function testTheSourceIsTheApplicationsChoice(): void
    {
        self::assertSame('sponsors', GitHubSponsorship::fromJson(Sponsorships::payload(), 'sponsors')?->source);
    }

    public function testAnAnnouncedCancellationEndsThePaidPeriodOnItsDate(): void
    {
        $membership = GitHubSponsorship::fromJson(Sponsorships::payload('pending_cancellation', payload: ['effective_date' => '2027-01-05T00:00:00-05:00']));

        self::assertSame(MembershipStatus::Cancelled, $membership?->status);
        self::assertSame([Sponsorships::TIER], $membership->levels);
        self::assertSame('2027-01-05T05:00:00+00:00', $membership->paidThrough?->format(\DATE_ATOM));
    }

    public function testAnAnnouncedCancellationWithoutADateLeavesTheEndUnknown(): void
    {
        self::assertNull(GitHubSponsorship::fromJson(Sponsorships::payload('pending_cancellation'))?->paidThrough);
        self::assertNull(GitHubSponsorship::fromJson(Sponsorships::payload('pending_cancellation', payload: ['effective_date' => null]))?->paidThrough);
    }

    public function testACancellationIsCancelledWithNoKnownEnd(): void
    {
        $membership = GitHubSponsorship::fromJson(Sponsorships::payload('cancelled', payload: ['effective_date' => '2027-01-01T00:00:00+00:00']));

        self::assertSame(MembershipStatus::Cancelled, $membership?->status);
        self::assertNull($membership->paidThrough);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ignored(): iterable
    {
        yield 'announced downgrade' => [Sponsorships::payload('pending_tier_change', payload: ['effective_date' => 'soon'])];
        yield 'action GitHub adds later' => [Sponsorships::payload('paused', sponsorship: ['sponsor' => null])];
        yield 'one-time sponsorship' => [Sponsorships::payload(tier: ['is_one_time' => true], sponsorship: ['sponsor' => null])];
    }

    #[DataProvider('ignored')]
    public function testWhatIsNoMembershipChangeIsNull(string $payload): void
    {
        self::assertNull(GitHubSponsorship::fromJson($payload));
    }

    public function testATierWithoutTheOneTimeFlagIsMonthly(): void
    {
        $payload = str_replace('"is_one_time":false,', '', Sponsorships::payload());

        self::assertStringNotContainsString('is_one_time', $payload);
        self::assertNotNull(GitHubSponsorship::fromJson($payload));
    }

    public function testTheFirstSponsorIdIsTaken(): void
    {
        self::assertSame('1', GitHubSponsorship::fromJson(Sponsorships::payload(sponsorship: ['sponsor' => ['id' => 1]]))?->memberId);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidPayloads(): iterable
    {
        yield 'not JSON' => ['{', '', 'not JSON'];
        yield 'no action' => [Sponsorships::payload(payload: ['action' => null]), 'action', 'not a string'];
        yield 'an action that is a number' => [Sponsorships::payload(payload: ['action' => 1]), 'action', 'not a string'];
        yield 'no sponsorship' => [Sponsorships::payload(payload: ['sponsorship' => null]), 'sponsorship', 'not an object'];
        yield 'no tier' => [Sponsorships::payload(sponsorship: ['tier' => null]), 'sponsorship.tier', 'not an object'];
        yield 'a one-time flag that is a string' => [Sponsorships::payload(tier: ['is_one_time' => 'false']), 'sponsorship.tier.is_one_time', 'not a boolean'];
        yield 'no sponsor' => [Sponsorships::payload(sponsorship: ['sponsor' => null]), 'sponsorship.sponsor.id', 'not a positive integer'];
        yield 'a sponsor without an id' => [Sponsorships::payload(sponsorship: ['sponsor' => ['login' => 'monalisa']]), 'sponsorship.sponsor.id', 'not a positive integer'];
        yield 'a sponsor id that is a string' => [Sponsorships::payload(sponsorship: ['sponsor' => ['id' => '2']]), 'sponsorship.sponsor.id', 'not a positive integer'];
        yield 'a sponsor id of zero' => [Sponsorships::payload(sponsorship: ['sponsor' => ['id' => 0]]), 'sponsorship.sponsor.id', 'not a positive integer'];
        yield 'no tier id' => [Sponsorships::payload(tier: ['node_id' => null]), 'sponsorship.tier.node_id', 'not a string'];
        yield 'an effective date that is a number' => [Sponsorships::payload('pending_cancellation', payload: ['effective_date' => 20270101]), 'effective_date', 'not a string'];
        yield 'an effective date that is not a moment' => [Sponsorships::payload('pending_cancellation', payload: ['effective_date' => 'next month']), 'effective_date', 'not an RFC 3339 moment'];
    }

    #[DataProvider('invalidPayloads')]
    public function testAPayloadOutsideGitHubsShapeIsRefusedWithItsPlace(string $json, string $path, string $reason): void
    {
        $this->expectExceptionObject(InvalidPayload::at($path, $reason));

        GitHubSponsorship::fromJson($json);
    }

    public function testATierIdOutsideTheShapeOfAnIdIsRefused(): void
    {
        $this->expectException(InvalidPayload::class);
        $this->expectExceptionMessageIsOrContains('The platform document is invalid at sponsorship: The entitlement is invalid: the level is not an id');

        GitHubSponsorship::fromJson(Sponsorships::payload(tier: ['node_id' => 'a/b']));
    }

    public function testTheLedgerKeepsTheTierUntilTheAnnouncedCancellation(): void
    {
        $ledger = new Ledger(new InMemoryEntitlementStore(), FeatureMap::of('github-sponsors', [Sponsorships::TIER => ['early-access'], 'T2' => ['credits']]));
        $now = new DateTimeImmutable('2026-12-21T00:00:00Z');

        self::assertSame(['early-access' => ChangeKind::Granted], $this->kinds($ledger->apply($this->read(Sponsorships::payload()), $now)));
        self::assertSame(['early-access' => ChangeKind::Shortened], $this->kinds($ledger->apply($this->read(Sponsorships::payload('pending_cancellation', payload: ['effective_date' => '2027-01-20T00:00:00+00:00'])), $now)));
        self::assertSame([], $ledger->apply($this->read(Sponsorships::payload('cancelled')), $now));
        self::assertTrue($ledger->has('github-sponsors', '2', 'early-access', new DateTimeImmutable('2027-01-19T23:59:59Z')));
        self::assertFalse($ledger->has('github-sponsors', '2', 'early-access', new DateTimeImmutable('2027-01-20T00:00:00Z')));
    }

    public function testTheLedgerChangesTheFeaturesWhenTheTierChanges(): void
    {
        $ledger = new Ledger(new InMemoryEntitlementStore(), FeatureMap::of('github-sponsors', [Sponsorships::TIER => ['early-access'], 'T2' => ['credits']]));
        $now = new DateTimeImmutable('2026-12-21T00:00:00Z');
        $ledger->apply($this->read(Sponsorships::payload()), $now);

        self::assertSame(['early-access' => ChangeKind::Ended, 'credits' => ChangeKind::Granted], $this->kinds($ledger->apply($this->read(Sponsorships::payload('tier_changed', tier: ['node_id' => 'T2'])), $now)));
    }

    private function read(string $payload): Membership
    {
        $membership = GitHubSponsorship::fromJson($payload);
        self::assertNotNull($membership);

        return $membership;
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
}
