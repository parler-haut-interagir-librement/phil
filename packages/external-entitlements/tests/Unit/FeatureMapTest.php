<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit;

use DateTimeImmutable;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\FeatureMap;
use Phil\ExternalEntitlements\Membership;
use Phil\ExternalEntitlements\MembershipStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FeatureMap::class)]
#[CoversClass(Membership::class)]
#[CoversClass(MembershipStatus::class)]
final class FeatureMapTest extends TestCase
{
    public function testAMembershipKeepsWhatTheAdapterRead(): void
    {
        $membership = Membership::of('patreon', 'm', MembershipStatus::Cancelled, ['1', '2'], new DateTimeImmutable('2027-01-01T00:00:00-05:00'));

        self::assertSame('patreon', $membership->source);
        self::assertSame('m', $membership->memberId);
        self::assertSame(MembershipStatus::Cancelled, $membership->status);
        self::assertSame(['1', '2'], $membership->levels);
        self::assertSame('2027-01-01T05:00:00+00:00', $membership->paidThrough?->format(\DATE_ATOM));
        self::assertNull(Membership::of('patreon', 'm', MembershipStatus::None)->paidThrough);
    }

    public function testAMembershipRefusesARepeatedLevel(): void
    {
        $this->expectExceptionObject(InvalidEntitlement::because('a level is listed twice'));

        Membership::of('patreon', 'm', MembershipStatus::Active, ['1', '1']);
    }

    public function testAMembershipRefusesALevelOutsideItsShape(): void
    {
        $this->expectExceptionMessageIsOrContains('the level is not an id');

        Membership::of('patreon', 'm', MembershipStatus::Active, ['a b']);
    }

    public function testAMembershipHasAHundredLevelsAtMost(): void
    {
        self::assertCount(100, Membership::of('patreon', 'm', MembershipStatus::Active, array_map(strval(...), range(1, 100)))->levels);

        $this->expectExceptionObject(InvalidEntitlement::because('a membership has 100 levels at most'));

        Membership::of('patreon', 'm', MembershipStatus::Active, array_map(strval(...), range(1, 101)));
    }

    public function testTheFeaturesOfEachLevelAndOfAnyPaymentAreSortedOnce(): void
    {
        $map = FeatureMap::of('patreon', [
            '101' => ['early-access', 'discord'],
            '202' => ['discord', 'credits'],
        ], ['supporter', 'discord']);

        self::assertSame(['101' => ['discord', 'early-access'], '202' => ['credits', 'discord']], $map->byLevel);
        self::assertSame(['discord', 'supporter'], $map->anyPaid);
        self::assertSame(
            ['credits', 'discord', 'early-access', 'supporter'],
            $map->featuresOf(Membership::of('patreon', 'm', MembershipStatus::Active, ['101', '202', '303'])),
        );
        self::assertSame(['discord', 'supporter'], $map->featuresOf(Membership::of('patreon', 'm', MembershipStatus::Lapsed)));
    }

    /**
     * @return iterable<string, array{MembershipStatus, list<string>}>
     */
    public static function statuses(): iterable
    {
        yield 'active' => [MembershipStatus::Active, ['early-access']];
        yield 'lapsed' => [MembershipStatus::Lapsed, ['early-access']];
        yield 'cancelled' => [MembershipStatus::Cancelled, ['early-access']];
        yield 'revoked' => [MembershipStatus::Revoked, []];
        yield 'none' => [MembershipStatus::None, []];
    }

    /**
     * @param list<string> $features
     */
    #[DataProvider('statuses')]
    public function testOnlyAPaidMembershipGrantsFeatures(MembershipStatus $status, array $features): void
    {
        $map = FeatureMap::of('patreon', ['101' => ['early-access']]);

        self::assertSame($features, $map->featuresOf(Membership::of('patreon', 'm', $status, ['101'])));
        self::assertSame([] !== $features, $status->hasPaid());
    }

    public function testAMembershipFromAnotherSourceIsRefused(): void
    {
        $this->expectExceptionObject(InvalidEntitlement::because('the membership comes from "ko-fi", the map is for "patreon"'));

        FeatureMap::of('patreon')->featuresOf(Membership::of('ko-fi', 'm', MembershipStatus::Active));
    }

    public function testAFeatureOutsideItsShapeIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the feature is not a key');

        FeatureMap::of('patreon', ['101' => ['Early Access']]);
    }

    public function testAFeatureOfAnyPaymentOutsideItsShapeIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the feature is not a key');

        FeatureMap::of('patreon', [], ['']);
    }

    public function testALevelOutsideItsShapeIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the level is not an id');

        FeatureMap::of('patreon', ['a b' => ['f']]);
    }

    public function testTheSourceIsAKey(): void
    {
        $this->expectExceptionMessageIsOrContains('the source is not a key');

        FeatureMap::of('Patreon');
    }
}
