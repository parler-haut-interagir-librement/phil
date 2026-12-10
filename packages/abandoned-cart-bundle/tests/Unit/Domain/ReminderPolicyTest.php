<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Domain;

use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;
use Phil\AbandonedCartBundle\Domain\ReminderPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReminderPolicy::class)]
final class ReminderPolicyTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $policy = new ReminderPolicy();

        self::assertSame(600, $policy->delayMinutes);
        self::assertSame(7, $policy->windowDays);
        self::assertSame(48, $policy->reopenHours);
        self::assertSame(90, $policy->retentionDays);
        self::assertSame(3, $policy->consentProofYears);
    }

    public function testTheConsentProofIsKeptThreeToTenYears(): void
    {
        self::assertSame(3, new ReminderPolicy(consentProofYears: 3)->consentProofYears);
        self::assertSame(10, new ReminderPolicy(consentProofYears: 10)->consentProofYears);
    }

    #[TestWith([2])]
    #[TestWith([11])]
    public function testAConsentProofOutOfItsBoundsIsRefused(int $years): void
    {
        $this->expectException(InvalidAbandonedCart::class);
        $this->expectExceptionMessageIs('The consent history of an address is kept 3 to 10 years after its withdrawal.');

        new ReminderPolicy(consentProofYears: $years);
    }

    public function testTheBoundsAreTaken(): void
    {
        $shortest = new ReminderPolicy(30, 1, 1, 60);
        $longest = new ReminderPolicy(10_080, 30, 168, 3_650);

        self::assertSame([30, 1, 1, 60], [$shortest->delayMinutes, $shortest->windowDays, $shortest->reopenHours, $shortest->retentionDays]);
        self::assertSame([10_080, 30, 168, 3_650], [$longest->delayMinutes, $longest->windowDays, $longest->reopenHours, $longest->retentionDays]);
    }

    public function testAWindowOneMinuteLongerThanTheDelayIsTaken(): void
    {
        self::assertSame(1_439, new ReminderPolicy(1_439, 1)->delayMinutes);
    }

    /**
     * @return iterable<string, array{int, int, int, int, string}>
     */
    public static function refused(): iterable
    {
        $delay = 'The delay before a reminder is 30 to 10 080 minutes.';
        $window = 'The window of a reminder is 1 to 30 days, longer than its delay.';
        $reopen = 'The link of a reminder reopens the cart for 1 to 168 hours.';
        $retention = 'A reminded cart is kept 60 to 3 650 days.';

        yield 'a delay too short' => [29, 7, 48, 90, $delay];
        yield 'a delay too long' => [10_081, 30, 48, 90, $delay];
        yield 'no window' => [600, 0, 48, 90, $window];
        yield 'a window too long' => [600, 31, 48, 90, $window];
        yield 'a window as long as the delay' => [1_440, 1, 48, 90, $window];
        yield 'a link that reopens nothing' => [600, 7, 0, 90, $reopen];
        yield 'a link open too long' => [600, 7, 169, 90, $reopen];
        yield 'a retention shorter than CASL asks' => [600, 7, 48, 59, $retention];
        yield 'a retention too long' => [600, 7, 48, 3_651, $retention];
    }

    #[DataProvider('refused')]
    public function testADelayOutOfItsBoundsIsRefused(int $delay, int $window, int $reopen, int $retention, string $message): void
    {
        $this->expectException(InvalidAbandonedCart::class);
        $this->expectExceptionMessageIs($message);

        new ReminderPolicy($delay, $window, $reopen, $retention);
    }
}
