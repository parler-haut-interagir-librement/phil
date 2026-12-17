<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\Kofi;

use DateTimeImmutable;
use Phil\ExternalEntitlements\Change;
use Phil\ExternalEntitlements\ChangeKind;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\FeatureMap;
use Phil\ExternalEntitlements\HashedEmailMembers;
use Phil\ExternalEntitlements\InMemoryEntitlementStore;
use Phil\ExternalEntitlements\Kofi\KofiPayment;
use Phil\ExternalEntitlements\Ledger;
use Phil\ExternalEntitlements\MembershipStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(KofiPayment::class)]
#[CoversClass(HashedEmailMembers::class)]
final class KofiPaymentTest extends TestCase
{
    public function testASubscriptionPaysAMonthAndPromisesNothingAfter(): void
    {
        $membership = KofiPayment::fromJson(Payments::json());

        self::assertSame('ko-fi', $membership?->source);
        self::assertSame(KofiPayment::memberId('fan@example.com'), $membership->memberId);
        self::assertSame(MembershipStatus::Cancelled, $membership->status);
        self::assertSame(['gold-tier'], $membership->levels);
        // Paid on 31 January: through the last day of February.
        self::assertSame('2027-02-28T10:00:00+00:00', $membership->paidThrough?->format(\DATE_ATOM));
    }

    public function testTheSourceIsTheApplicationsChoice(): void
    {
        self::assertSame('ko-fi-fr', KofiPayment::fromJson(Payments::json(), 'ko-fi-fr')?->source);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherPayments(): iterable
    {
        yield 'donation' => ['Donation'];
        yield 'commission' => ['Commission'];
        yield 'shop order' => ['Shop Order'];
        yield 'lowercase subscription' => ['subscription'];
    }

    #[DataProvider('otherPayments')]
    public function testAPaymentOtherThanASubscriptionIsNoMembership(string $type): void
    {
        self::assertNull(KofiPayment::fromJson(Payments::json(['type' => $type, 'email' => null])));
    }

    public function testASubscriptionWithoutATierHasNoLevel(): void
    {
        $payment = Payments::payment();
        unset($payment['tier_name']);

        self::assertSame([], KofiPayment::fromDocument($payment)?->levels);
        self::assertSame([], KofiPayment::fromJson(Payments::json(['tier_name' => null]))?->levels);
        self::assertSame([], KofiPayment::fromJson(Payments::json(['tier_name' => ' !! ']))?->levels);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function tierNames(): iterable
    {
        yield 'words' => ['Gold Tier', 'gold-tier'];
        yield 'spaces and punctuation around' => ['  -- Gold   Tier! ', 'gold-tier'];
        yield 'digits kept' => ['Tier 3', 'tier-3'];
        yield 'letters outside ASCII' => ['Fée café', 'f-e-caf'];
        yield 'nothing left' => ['!!!', null];
        yield 'empty' => ['', null];
        yield 'cut to an id' => [str_repeat('a', 200), str_repeat('a', 191)];
        yield 'cut on a dash' => [str_repeat('a', 190).' b', str_repeat('a', 190)];
        yield 'cut after leading punctuation' => ['!'.str_repeat('a', 191), str_repeat('a', 191)];
    }

    #[DataProvider('tierNames')]
    public function testATierNameBecomesALevel(string $tierName, ?string $level): void
    {
        self::assertSame($level, KofiPayment::level($tierName));
    }

    public function testTheMemberIdIsTheHashOfTheAddressInLowercase(): void
    {
        self::assertSame('sha256:'.hash('sha256', 'fan@example.com'), KofiPayment::memberId(" Fan@Example.COM\n"));
        self::assertSame(KofiPayment::memberId('fan@example.com'), new HashedEmailMembers()->memberId(" Fan@Example.COM\n"));
    }

    public function testTheApplicationNamesTheMemberOfAnAddress(): void
    {
        $members = new AccountsByEmail(['fan@example.com' => 'user-42']);

        self::assertSame('user-42', KofiPayment::fromJson(Payments::json(), members: $members)?->memberId);
        self::assertSame('user-42', KofiPayment::fromDocument(Payments::payment(), members: $members)?->memberId);
        self::assertSame(KofiPayment::memberId('other@example.com'), KofiPayment::fromJson(Payments::json(['email' => 'other@example.com']), members: $members)?->memberId);
    }

    public function testAMemberIdOfTheApplicationThatIsNoIdIsRefused(): void
    {
        $this->expectException(InvalidPayload::class);
        $this->expectExceptionMessageIsOrContains('the member id is not an id');

        KofiPayment::fromJson(Payments::json(), members: new AccountsByEmail(['fan@example.com' => 'user 42']));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidPayments(): iterable
    {
        yield 'not JSON' => ['{', '', 'not JSON'];
        yield 'a list' => ['[]', '', 'not a JSON object'];
        yield 'no type' => [Payments::json(['type' => null]), 'type', 'not a string'];
        yield 'a type that is a number' => [Payments::json(['type' => 1]), 'type', 'not a string'];
        yield 'no email' => [Payments::json(['email' => null]), 'email', 'not a string'];
        yield 'an empty email' => [Payments::json(['email' => " \t"]), 'email', 'empty'];
        yield 'no timestamp' => [Payments::json(['timestamp' => null]), 'timestamp', 'not a string'];
        yield 'a timestamp that is not a moment' => [Payments::json(['timestamp' => 'tomorrow']), 'timestamp', 'not an RFC 3339 moment'];
        yield 'a tier name that is a number' => [Payments::json(['tier_name' => 3]), 'tier_name', 'not a string'];
    }

    #[DataProvider('invalidPayments')]
    public function testAPaymentOutsideKofisShapeIsRefusedWithItsPlace(string $json, string $path, string $reason): void
    {
        $this->expectExceptionObject(InvalidPayload::at($path, $reason));

        KofiPayment::fromJson($json);
    }

    public function testASourceThatIsNotAKeyIsRefused(): void
    {
        $this->expectException(InvalidPayload::class);
        $this->expectExceptionMessageIsOrContains('The platform document is invalid: The entitlement is invalid: the source is not a key');

        KofiPayment::fromJson(Payments::json(), 'Ko-fi');
    }

    public function testTheLedgerHonoursTheMonthPaidAndNoMore(): void
    {
        $ledger = new Ledger(new InMemoryEntitlementStore(), FeatureMap::of('ko-fi', ['gold-tier' => ['early-access']], ['supporter']));
        $membership = KofiPayment::fromJson(Payments::json());
        self::assertNotNull($membership);
        $paidOn = new DateTimeImmutable('2027-01-31T10:00:00Z');

        $changes = $ledger->apply($membership, $paidOn);

        self::assertSame([ChangeKind::Granted, ChangeKind::Granted], array_map(static fn (Change $change): ChangeKind => $change->kind, $changes));
        self::assertSame([], $ledger->apply($membership, $paidOn));
        self::assertTrue($ledger->has('ko-fi', $membership->memberId, 'early-access', new DateTimeImmutable('2027-02-28T09:59:59Z')));
        self::assertSame([], $ledger->features('ko-fi', $membership->memberId, new DateTimeImmutable('2027-02-28T10:00:00Z')));
    }

    public function testANewTierTakesEffectAtItsPaymentAndTheFormerRunsToTheEndOfItsMonth(): void
    {
        $ledger = new Ledger(new InMemoryEntitlementStore(), FeatureMap::of('ko-fi', ['gold-tier' => ['early-access'], 'silver-tier' => ['credits']], ['supporter']));
        $gold = KofiPayment::fromJson(Payments::json(['timestamp' => '2027-01-10T10:00:00Z']));
        $silver = KofiPayment::fromJson(Payments::json(['timestamp' => '2027-01-20T10:00:00Z', 'tier_name' => 'Silver Tier']));
        self::assertNotNull($gold);
        self::assertNotNull($silver);
        $ledger->apply($gold, new DateTimeImmutable('2027-01-10T10:00:00Z'));

        $changes = $ledger->apply($silver, new DateTimeImmutable('2027-01-20T10:00:00Z'));

        self::assertSame(['supporter' => ChangeKind::Extended, 'credits' => ChangeKind::Granted], array_column(array_map(static fn (Change $change): array => [$change->after->feature, $change->kind], $changes), 1, 0));
        self::assertSame(['credits', 'early-access', 'supporter'], $ledger->features('ko-fi', $silver->memberId, new DateTimeImmutable('2027-02-10T09:59:59Z')));
        self::assertSame(['credits', 'supporter'], $ledger->features('ko-fi', $silver->memberId, new DateTimeImmutable('2027-02-10T10:00:00Z')));
        self::assertSame([], $ledger->features('ko-fi', $silver->memberId, new DateTimeImmutable('2027-02-20T10:00:00Z')));
    }

    public function testAPaymentReceivedAfterItsMonthGrantsNothing(): void
    {
        $ledger = new Ledger(new InMemoryEntitlementStore(), FeatureMap::of('ko-fi', [], ['supporter']));
        $membership = KofiPayment::fromJson(Payments::json());
        self::assertNotNull($membership);

        self::assertSame([], $ledger->apply($membership, new DateTimeImmutable('2027-03-01T00:00:00Z')));
    }
}
