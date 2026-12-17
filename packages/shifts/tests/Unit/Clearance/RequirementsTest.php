<?php

declare(strict_types=1);

namespace Phil\Shifts\Tests\Unit\Clearance;

use Closure;
use DateTimeImmutable;
use Phil\Shifts\Clearance\Attestation;
use Phil\Shifts\Clearance\BackgroundCheck;
use Phil\Shifts\Clearance\CheckResult;
use Phil\Shifts\Clearance\ExpiryNotice;
use Phil\Shifts\Clearance\Requirements;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Exception\ShiftRefused;
use Phil\Shifts\Tests\Fixtures\Shifts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Requirements::class)]
#[CoversClass(Attestation::class)]
#[CoversClass(BackgroundCheck::class)]
#[CoversClass(CheckResult::class)]
#[CoversClass(ExpiryNotice::class)]
#[CoversClass(ShiftRefused::class)]
final class RequirementsTest extends TestCase
{
    public function testAShiftWithoutARoleOrWithAnUnlistedRoleAsksNothing(): void
    {
        $requirements = $this->requirements();

        self::assertSame([], $requirements->of(Shifts::desk()));
        self::assertSame([], $requirements->of(Shifts::desk(role: 'cashier')));
        self::assertSame([], $requirements->missing(Shifts::desk(role: 'cashier'), [], null));
        $requirements->assertCleared(Shifts::desk(), [], null);
        self::assertSame([], new Requirements()->of(Shifts::desk(role: 'first-aid')));
    }

    public function testARoleAsksItsAttestationsAndABackgroundCheckWhenItWorksWithMinors(): void
    {
        $requirements = $this->requirements();

        self::assertSame(['first-aid-card'], $requirements->of(Shifts::desk(role: 'first-aid')));
        self::assertSame(['food-handling', 'background-check'], $requirements->of(Shifts::desk(role: 'kids-corner')));
        self::assertSame(['background-check'], $requirements->of(Shifts::desk(role: 'youth.mentor')));
        self::assertSame(['first-aid-card', 'background-check'], new Requirements(['first-aid' => ['first-aid-card', 'first-aid-card']], ['first-aid'])->of(Shifts::desk(role: 'first-aid')));
        self::assertSame(['cpr', 'first-aid-card'], new Requirements(['first-aid' => ['cpr', 'cpr', 'first-aid-card']])->of(Shifts::desk(role: 'first-aid')));
        self::assertSame(Requirements::CHECK_MONTHS, $requirements->checkMonths);
        self::assertSame(Requirements::NOTICE_DAYS, $requirements->noticeDays);
    }

    public function testARoleIsRefusedWithoutAValidAttestation(): void
    {
        $requirements = $this->requirements();
        $shift = Shifts::desk(role: 'first-aid');

        self::assertSame(['first-aid-card'], $requirements->missing($shift, [], null));
        $this->assertRefused(ShiftRefused::ATTESTATION_REQUIRED, static fn () => $requirements->assertCleared($shift, [], null));

        // Another kind, another volunteer's kind or one that expires during the shift does not count.
        $other = new Attestation('ada', 'food-handling', new DateTimeImmutable('2026-01-01T00:00:00Z'), new DateTimeImmutable('2027-01-01T00:00:00Z'));
        $expiring = new Attestation('ada', 'first-aid-card', new DateTimeImmutable('2024-11-28T00:00:00Z'), Shifts::at('11:59:59'));
        self::assertSame(['first-aid-card'], $requirements->missing($shift, [$other, $expiring], null));
        $this->assertRefused(ShiftRefused::ATTESTATION_REQUIRED, static fn () => $requirements->assertCleared($shift, [$other, $expiring], null));

        // Issued after the start does not count either: the whole shift needs it.
        $late = new Attestation('ada', 'first-aid-card', Shifts::at('09:00:01'), new DateTimeImmutable('2027-11-28T00:00:00Z'));
        self::assertSame(['first-aid-card'], $requirements->missing($shift, [$late], null));

        $exact = new Attestation('ada', 'first-aid-card', Shifts::at('09:00:00'), Shifts::at('12:00:00'));
        self::assertSame([], $requirements->missing($shift, [$other, $expiring, $exact], null));
        $requirements->assertCleared($shift, [$exact], null);
    }

    public function testARoleWithMinorsIsRefusedWithoutACheckClearedAndRecent(): void
    {
        $requirements = $this->requirements();
        $shift = Shifts::desk(role: 'youth.mentor');
        $cleared = new BackgroundCheck('ada', new DateTimeImmutable('2024-01-10T00:00:00Z'), CheckResult::Cleared);

        self::assertSame(['background-check'], $requirements->missing($shift, [], null));
        $this->assertRefused(ShiftRefused::BACKGROUND_CHECK_REQUIRED, static fn () => $requirements->assertCleared($shift, [], null));
        $this->assertRefused(ShiftRefused::BACKGROUND_CHECK_REQUIRED, static fn () => $requirements->assertCleared($shift, [], new BackgroundCheck('ada', new DateTimeImmutable('2024-01-10T00:00:00Z'), CheckResult::NotCleared)));
        $requirements->assertCleared($shift, [], $cleared);

        // A check made after the start, or one that expires before the end, does not hold.
        self::assertSame(['background-check'], $requirements->missing($shift, [], new BackgroundCheck('ada', Shifts::at('09:00:01'), CheckResult::Cleared)));
        self::assertSame([], $requirements->missing($shift, [], new BackgroundCheck('ada', Shifts::at('09:00:00'), CheckResult::Cleared)));
        self::assertSame([], $requirements->missing($shift, [], new BackgroundCheck('ada', new DateTimeImmutable('2023-11-28T12:00:00Z'), CheckResult::Cleared)));
        self::assertSame(['background-check'], $requirements->missing($shift, [], new BackgroundCheck('ada', new DateTimeImmutable('2023-11-28T11:59:59Z'), CheckResult::Cleared)));

        // A stricter policy applies at once to the check already made.
        self::assertSame(['background-check'], new Requirements([], ['youth.mentor'], 12)->missing($shift, [], $cleared));
    }

    public function testTheCheckIsReportedBeforeTheAttestations(): void
    {
        $requirements = $this->requirements();
        $shift = Shifts::desk(role: 'kids-corner');
        $food = new Attestation('ada', 'food-handling', new DateTimeImmutable('2026-01-01T00:00:00Z'), new DateTimeImmutable('2027-01-01T00:00:00Z'));
        $check = new BackgroundCheck('ada', new DateTimeImmutable('2026-01-01T00:00:00Z'), CheckResult::Cleared);

        self::assertSame(['food-handling', 'background-check'], $requirements->missing($shift, [], null));
        $this->assertRefused(ShiftRefused::BACKGROUND_CHECK_REQUIRED, static fn () => $requirements->assertCleared($shift, [], null));
        $this->assertRefused(ShiftRefused::BACKGROUND_CHECK_REQUIRED, static fn () => $requirements->assertCleared($shift, [$food], null));
        $this->assertRefused(ShiftRefused::ATTESTATION_REQUIRED, static fn () => $requirements->assertCleared($shift, [], $check));
        $requirements->assertCleared($shift, [$food], $check);
    }

    public function testACheckExpiresAfterTheMonthsOfThePolicy(): void
    {
        $requirements = $this->requirements();
        $check = new BackgroundCheck('ada', new DateTimeImmutable('2024-01-10T08:00:00-05:00'), CheckResult::Cleared);

        self::assertSame('2024-01-10T13:00:00+00:00', $check->checkedAt->format(\DATE_ATOM));
        self::assertTrue($check->isCleared());
        self::assertFalse(new BackgroundCheck('ada', $check->checkedAt, CheckResult::NotCleared)->isCleared());
        self::assertSame('2027-01-10T13:00:00+00:00', $requirements->expiryOf($check)->format(\DATE_ATOM));
        self::assertSame('2025-01-10T13:00:00+00:00', new Requirements(checkMonths: 12)->expiryOf($check)->format(\DATE_ATOM));
        self::assertSame('2023-11-28T09:00:00+00:00', $requirements->checksExpiredBy(Shifts::at('09:00:00'))->format(\DATE_ATOM));
        self::assertSame('2026-12-28T09:00:00+00:00', $requirements->noticeHorizon(Shifts::at('09:00:00'))->format(\DATE_ATOM));
        self::assertSame('2026-12-05T09:00:00+00:00', new Requirements(noticeDays: 7)->noticeHorizon(Shifts::at('09:00:00'))->format(\DATE_ATOM));
    }

    public function testANoticeGoesOutForWhatExpiresWithinTheDaysOfNotice(): void
    {
        $requirements = new Requirements(checkMonths: 12, noticeDays: 10);
        $now = new DateTimeImmutable('2026-12-01T00:00:00Z');
        $attestations = [
            new Attestation('ada', 'first-aid-card', new DateTimeImmutable('2024-01-01T00:00:00Z'), $now),
            new Attestation('ada', 'food-handling', new DateTimeImmutable('2024-01-01T00:00:00Z'), new DateTimeImmutable('2026-12-01T00:00:01Z')),
            new Attestation('bob', 'first-aid-card', new DateTimeImmutable('2024-01-01T00:00:00Z'), new DateTimeImmutable('2026-12-11T00:00:00Z')),
            new Attestation('cy', 'first-aid-card', new DateTimeImmutable('2024-01-01T00:00:00Z'), new DateTimeImmutable('2026-12-11T00:00:01Z')),
        ];
        $checks = [
            new BackgroundCheck('ada', new DateTimeImmutable('2025-12-01T00:00:00Z'), CheckResult::Cleared),
            new BackgroundCheck('bob', new DateTimeImmutable('2025-12-11T00:00:00Z'), CheckResult::Cleared),
            new BackgroundCheck('cy', new DateTimeImmutable('2025-12-11T00:00:01Z'), CheckResult::Cleared),
            new BackgroundCheck('dee', new DateTimeImmutable('2025-12-05T00:00:00Z'), CheckResult::NotCleared),
        ];

        $notices = $requirements->notices($attestations, $checks, $now);

        self::assertSame([
            ['ada', 'food-handling', '2026-12-01T00:00:01+00:00', false],
            ['bob', 'first-aid-card', '2026-12-11T00:00:00+00:00', false],
            ['bob', 'background-check', '2026-12-11T00:00:00+00:00', true],
        ], array_map(static fn (ExpiryNotice $notice): array => [$notice->volunteer, $notice->kind, $notice->expiresAt->format(\DATE_ATOM), $notice->isBackgroundCheck()], $notices));
        self::assertSame([], $requirements->notices([], [], $now));
    }

    public function testAnAttestationKeepsItsInstantsInUtcAndExpiresAfterItIsIssued(): void
    {
        $attestation = new Attestation('ada', 'first-aid-card', new DateTimeImmutable('2026-01-01T00:00:00-05:00'), new DateTimeImmutable('2026-01-01T05:00:01Z'));

        self::assertSame('ada', $attestation->volunteer);
        self::assertSame('first-aid-card', $attestation->kind);
        self::assertSame('2026-01-01T05:00:00+00:00', $attestation->issuedAt->format(\DATE_ATOM));
        self::assertSame('2026-01-01T05:00:01+00:00', $attestation->expiresAt->format(\DATE_ATOM));

        $this->expectExceptionObject(InvalidShift::because('An attestation expires after it is issued.'));
        new Attestation('ada', 'first-aid-card', new DateTimeImmutable('2026-01-01T00:00:00-05:00'), new DateTimeImmutable('2026-01-01T05:00:00Z'));
    }

    /**
     * @param Closure(): mixed $build
     */
    #[DataProvider('refused')]
    public function testValuesOutsideTheirBoundsAreRefused(Closure $build, string $message): void
    {
        $this->expectExceptionObject(InvalidShift::because($message));

        $build();
    }

    /**
     * @return iterable<string, array{Closure(): mixed, string}>
     */
    public static function refused(): iterable
    {
        $kind = 'The kind of attestation is 1 to 64 lowercase letters, digits, "_", "." and "-", starting with a letter or a digit.';

        yield 'a role that is not one' => [static fn (): Requirements => new Requirements(['first aid' => ['card']]), 'A role is 1 to 64 letters, digits, "_", ".", ":" and "-".'];
        yield 'a numeric role is one' => [static fn (): Requirements => new Requirements(['42' => ['Card']]), $kind];
        yield 'a kind that is not one' => [static fn (): Requirements => new Requirements(['first-aid' => ['card', 'Card']]), $kind];
        yield 'the kind of a check as an attestation' => [static fn (): Requirements => new Requirements(['first-aid' => ['background-check']]), 'The kind "background-check" is the one of a background check, not of an attestation.'];
        yield 'a role with minors that is not one' => [static fn (): Requirements => new Requirements([], ['youth', 'kids corner']), 'A role is 1 to 64 letters, digits, "_", ".", ":" and "-".'];
        yield 'no month' => [static fn (): Requirements => new Requirements(checkMonths: 0), 'A background check holds 1 to 120 months.'];
        yield 'too many months' => [static fn (): Requirements => new Requirements(checkMonths: 121), 'A background check holds 1 to 120 months.'];
        yield 'no day of notice' => [static fn (): Requirements => new Requirements(noticeDays: 0), 'A notice goes out 1 to 365 days before an expiry.'];
        yield 'too many days of notice' => [static fn (): Requirements => new Requirements(noticeDays: 366), 'A notice goes out 1 to 365 days before an expiry.'];
        yield 'an attestation of nobody' => [static fn (): Attestation => new Attestation(' ada', 'card', new DateTimeImmutable(), new DateTimeImmutable('+1 day')), 'The volunteer is 1 to 191 characters, without control characters or surrounding spaces.'];
        yield 'an attestation of a check' => [static fn (): Attestation => new Attestation('ada', 'background-check', new DateTimeImmutable(), new DateTimeImmutable('+1 day')), 'The kind "background-check" is the one of a background check, not of an attestation.'];
        yield 'a check of nobody' => [static fn (): BackgroundCheck => new BackgroundCheck('', new DateTimeImmutable(), CheckResult::Cleared), 'The volunteer is 1 to 191 characters, without control characters or surrounding spaces.'];
    }

    public function testTheBoundsAreAccepted(): void
    {
        $requirements = new Requirements(['42' => ['card']], [], 120, 365);

        self::assertSame(120, $requirements->checkMonths);
        self::assertSame(365, $requirements->noticeDays);
        self::assertSame(1, new Requirements(checkMonths: 1, noticeDays: 1)->checkMonths);
        self::assertSame(1, new Requirements(checkMonths: 1, noticeDays: 1)->noticeDays);
        self::assertSame('card', Requirements::kind('card'));
    }

    private function requirements(): Requirements
    {
        return new Requirements(
            ['first-aid' => ['first-aid-card'], 'kids-corner' => ['food-handling']],
            ['kids-corner', 'youth.mentor'],
        );
    }

    /**
     * @param Closure(): mixed $operation
     */
    private function assertRefused(string $reason, Closure $operation): void
    {
        try {
            $operation();
            self::fail('The operation was not refused.');
        } catch (ShiftRefused $shiftRefused) {
            self::assertSame($reason, $shiftRefused->reason);
        }
    }
}
