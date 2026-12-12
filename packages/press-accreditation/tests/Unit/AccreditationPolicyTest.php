<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Tests\Unit;

use Phil\PressAccreditation\AccreditationPolicy;
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Role;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccreditationPolicy::class)]
final class AccreditationPolicyTest extends TestCase
{
    public function testByDefaultEveryRoleIsAccreditedOnOneProofWithoutLimit(): void
    {
        $policy = new AccreditationPolicy();

        self::assertSame(Role::cases(), $policy->roles);
        self::assertSame(1, $policy->minProofs);
        self::assertNull($policy->closesOn);
        self::assertSame([], $policy->capacity);
        self::assertNull($policy->capacityOf(Role::Photographer));
        $policy->checkRequest(Role::Creator, ['https://example.com/a'], Moments::at('2030-01-01'));
    }

    public function testTheRolesAreKeptOnceInTheOrderOfTheCases(): void
    {
        self::assertSame([Role::Reporter, Role::Audio], new AccreditationPolicy([Role::Audio, Role::Reporter, Role::Audio])->roles);
    }

    public function testARoleNotAccreditedIsRefused(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('the desk does not accredit the role "creator"'));

        new AccreditationPolicy([Role::Reporter])->checkRequest(Role::Creator, ['https://example.com/a'], Moments::at('2027-05-01'));
    }

    public function testTheProofsAreAsManyAsAsked(): void
    {
        $policy = new AccreditationPolicy(minProofs: 2);
        $policy->checkProofs(['https://example.com/a', 'https://example.com/b']);

        $this->expectExceptionObject(InvalidAccreditation::because('the desk asks for 2 links to published work'));

        $policy->checkRequest(Role::Reporter, ['https://example.com/a'], Moments::at('2027-05-01'));
    }

    public function testNoProofMayBeAsked(): void
    {
        new AccreditationPolicy(minProofs: 0)->checkProofs([]);
        self::assertSame(5, new AccreditationPolicy(minProofs: 5)->minProofs);

        $this->expectExceptionObject(InvalidAccreditation::because('the desk asks for 1 links to published work'));

        new AccreditationPolicy()->checkProofs([]);
    }

    public function testTheProofsAskedAreAtMostFive(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('an applicant shows 0 to 5 proofs'));

        new AccreditationPolicy(minProofs: 6);
    }

    public function testTheProofsAskedAreNotNegative(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('an applicant shows 0 to 5 proofs'));

        new AccreditationPolicy(minProofs: -1);
    }

    public function testTheRequestsCloseAfterTheLastDayWhereItWasGiven(): void
    {
        $policy = new AccreditationPolicy(closesOn: Moments::at('2027-05-31 23:30'));

        self::assertSame('2027-05-31 00:00:00 UTC', $policy->closesOn?->format('Y-m-d H:i:s T'));
        $policy->checkRequest(Role::Reporter, ['https://example.com/a'], Moments::at('2027-05-31 23:59'));

        $this->expectExceptionObject(InvalidAccreditation::because('the requests are closed'));

        $policy->checkRequest(Role::Reporter, ['https://example.com/a'], Moments::at('2027-06-01 00:00'));
    }

    public function testTheCapacityOfARoleIsKeptInTheOrderOfTheCases(): void
    {
        $policy = new AccreditationPolicy(capacity: ['videographer' => 3, 'photographer' => 1]);

        self::assertSame(['photographer' => 1, 'videographer' => 3], $policy->capacity);
        self::assertSame(1, $policy->capacityOf(Role::Photographer));
        self::assertSame(3, $policy->capacityOf(Role::Videographer));
        self::assertNull($policy->capacityOf(Role::Reporter));
    }

    public function testACapacityIsOneOrMore(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('the places of the role "audio" are 1 or more'));

        new AccreditationPolicy(capacity: ['reporter' => 1, 'audio' => 0]);
    }

    public function testACapacityNamesARole(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('"pilot" is not a role'));

        new AccreditationPolicy(capacity: ['reporter' => 1, 'pilot' => 2]);
    }
}
