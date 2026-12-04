<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use DateTimeImmutable;
use Phil\Invitations\Exception\InvalidInvitation;
use Phil\Invitations\InvitationPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvitationPolicy::class)]
final class InvitationPolicyTest extends TestCase
{
    public function testTheDefaultsAreSecure(): void
    {
        $policy = new InvitationPolicy();
        $now = new DateTimeImmutable('2026-12-01 10:00:00');

        self::assertSame('2026-12-08 10:00:00', $policy->expiry($now)->format('Y-m-d H:i:s'));
        self::assertSame(20, $policy->maxPending);
        self::assertSame(50, $policy->maxPerWindow);
        self::assertSame('P1D', $policy->windowDuration);
        self::assertSame(1, $policy->window->d);
        self::assertSame(3, $policy->maxResends);
        self::assertSame(50, $policy->defaultSharedUses);
    }

    public function testAnExpiryIsAskedPerInvitation(): void
    {
        $now = new DateTimeImmutable('2026-12-01 10:00:00');

        self::assertSame('2026-12-01 22:00:00', new InvitationPolicy()->expiry($now, 'PT12H')->format('Y-m-d H:i:s'));
        self::assertSame('2027-03-01 10:00:00', new InvitationPolicy()->expiry($now, 'P90D')->format('Y-m-d H:i:s'));
    }

    public function testTheLimitsAreInclusive(): void
    {
        $policy = new InvitationPolicy('P90D', 1, 10_000, 'PT1S', 16, 10_000);

        self::assertSame(1, $policy->maxPending);
        self::assertSame(10_000, $policy->maxPerWindow);
        self::assertSame(16, $policy->maxResends);
        self::assertSame(10_000, $policy->defaultSharedUses);
        self::assertSame(0, new InvitationPolicy(maxResends: 0)->maxResends);
        self::assertSame(1, new InvitationPolicy(maxPerWindow: 1, defaultSharedUses: 1)->defaultSharedUses);
    }

    public function testAnExpiryPastNinetyDaysIsRefused(): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains('valid ninety days at the most');

        new InvitationPolicy()->expiry(new DateTimeImmutable('2026-12-01'), 'P90DT1S');
    }

    /**
     * @return iterable<string, array{callable(): InvitationPolicy, string}>
     */
    public static function refused(): iterable
    {
        yield 'validity past ninety days' => [static fn (): InvitationPolicy => new InvitationPolicy('P91D'), 'valid ninety days at the most'];
        yield 'malformed validity' => [static fn (): InvitationPolicy => new InvitationPolicy('7 days'), 'The validity "7 days" is not an ISO 8601 duration'];
        yield 'zero validity' => [static fn (): InvitationPolicy => new InvitationPolicy('PT0S'), 'The validity "PT0S" is longer than zero.'];
        yield 'malformed window' => [static fn (): InvitationPolicy => new InvitationPolicy(windowDuration: 'day'), 'The window "day"'];
        yield 'zero pending' => [static fn (): InvitationPolicy => new InvitationPolicy(maxPending: 0), 'The limit "maxPending" is 1 to 10000.'];
        yield 'too many pending' => [static fn (): InvitationPolicy => new InvitationPolicy(maxPending: 10_001), 'The limit "maxPending" is 1 to 10000.'];
        yield 'zero per window' => [static fn (): InvitationPolicy => new InvitationPolicy(maxPerWindow: 0), 'The limit "maxPerWindow" is 1 to 10000.'];
        yield 'too many per window' => [static fn (): InvitationPolicy => new InvitationPolicy(maxPerWindow: 10_001), 'The limit "maxPerWindow" is 1 to 10000.'];
        yield 'zero shared uses' => [static fn (): InvitationPolicy => new InvitationPolicy(defaultSharedUses: 0), 'The limit "defaultSharedUses" is 1 to 10000.'];
        yield 'too many shared uses' => [static fn (): InvitationPolicy => new InvitationPolicy(defaultSharedUses: 10_001), 'The limit "defaultSharedUses" is 1 to 10000.'];
        yield 'negative resends' => [static fn (): InvitationPolicy => new InvitationPolicy(maxResends: -1), 'sent again 0 to 16 times'];
        yield 'too many resends' => [static fn (): InvitationPolicy => new InvitationPolicy(maxResends: 17), 'sent again 0 to 16 times'];
    }

    /**
     * @param callable(): InvitationPolicy $make
     */
    #[DataProvider('refused')]
    public function testAPolicyIsRefused(callable $make, string $message): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains($message);

        $make();
    }

    public function testADurationIsRead(): void
    {
        self::assertSame(30, InvitationPolicy::duration('P30D', 'retention')->d);
    }
}
