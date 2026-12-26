<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Infrastructure;

use Closure;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Domain\CancellationReason;
use Phil\BookingBundle\Domain\DepositState;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Infrastructure\Http\Refusals;
use Phil\BookingBundle\Tests\Fixture\Site;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\Reservation\Decision;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;
use Phil\ReservationBundle\Infrastructure\Translation\ViolationMessages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Refusals::class)]
#[CoversClass(GuestRefused::class)]
final class RefusalsTest extends TestCase
{
    /**
     * @return iterable<string, array{Closure(): GuestRefused, string, string}>
     */
    public static function refusals(): iterable
    {
        yield 'unknown' => [static fn (): GuestRefused => GuestRefused::unknownAppointment('a'.str_repeat('é', 64)), 'unknown', 'No appointment of the page has the reservation "a'.str_repeat('é', 63).'".'];
        yield 'private' => [static fn (): GuestRefused => GuestRefused::privateType('a'), 'private', 'The appointment type "a" is booked by a private link or a proposal only.'];
        yield 'link' => [GuestRefused::linkNotUsable(...), 'link', 'The private link is unknown, revoked, expired, spent or of another type.'];
        yield 'proposal' => [GuestRefused::proposalClosed(...), 'proposal', 'The proposal is unknown, answered, withdrawn or expired.'];
        yield 'not proposed' => [GuestRefused::notProposed(...), 'start', 'The start is not one of the times proposed.'];
        yield 'past' => [GuestRefused::past(...), 'start', 'The start is past.'];
        yield 'not free' => [GuestRefused::notFree(...), 'start', 'A time proposed cannot be booked.'];
        yield 'not live' => [static fn (): GuestRefused => GuestRefused::notLive('r'), 'not_live', 'The appointment "r" is cancelled or expired.'];
        yield 'started' => [static fn (): GuestRefused => GuestRefused::started('r'), 'started', 'The appointment "r" has started: it is no longer changed on the page.'];
        yield 'not cancellable' => [static fn (): GuestRefused => GuestRefused::notCancellable('a'), 'not_cancellable', 'An appointment of the type "a" is not cancelled on the page.'];
        yield 'no deposit' => [static fn (): GuestRefused => GuestRefused::noDeposit('r'), 'deposit', 'The appointment "r" waits for no deposit.'];
        yield 'deposit first' => [static fn (): GuestRefused => GuestRefused::depositAwaited('r'), 'deposit_first', 'The deposit of the appointment "r" is paid before it is moved.'];
        yield 'closed' => [static fn (): GuestRefused => GuestRefused::questionsClosed('f'), 'closed', 'No form "f" takes the answers of an appointment.'];
        yield 'package' => [GuestRefused::packageNotUsable(...), 'package', 'The package is unknown, expired, of another person or for another type.'];
        yield 'package spent' => [GuestRefused::packageSpent(...), 'package_spent', 'The package has no session left.'];
    }

    /**
     * @param Closure(): GuestRefused $refusal
     */
    #[DataProvider('refusals')]
    public function testAReasonIsReadInTheLanguageOfTheReader(Closure $refusal, string $reason, string $message): void
    {
        $refused = $refusal();
        self::assertSame([$reason, $message], [$refused->reason, $refused->getMessage()]);

        foreach (['en', 'fr'] as $locale) {
            $site = new Site();
            $site->translator->setLocale($locale);
            $refusals = new Refusals(new ViolationMessages($site->translator), $site->translator);

            self::assertSame([$site->translator->trans('refusal.'.$reason, domain: 'phil_booking')], $refusals->of($refused));
            self::assertTrue($site->translator->getCatalogue($locale)->defines('refusal.'.$reason, 'phil_booking'));
        }
    }

    public function testTheOtherRefusals(): void
    {
        $site = new Site();
        $refusals = new Refusals(new ViolationMessages($site->translator), $site->translator);
        $start = ['This time cannot be booked. Choose another one.'];

        self::assertSame($start, $refusals->of(AppointmentRefused::offStep('a', 15)));
        self::assertSame($start, $refusals->of(new ReservationRefused(new Decision([]))));
        self::assertSame(['Check the name, the address and the note.'], $refusals->of(InvalidDefinition::because('x')));

        try {
            $site->world->bookings->book('consultation', World::at('2027-03-03 20:00'), World::guest());
            self::fail('Closed.');
        } catch (ReservationRefused $reservationRefused) {
            self::assertSame(['This time is outside the opening hours.'], $refusals->of($reservationRefused));
        }
    }

    public function testEveryStateAndReasonHasAName(): void
    {
        $site = new Site();
        $keys = [
            ...array_map(static fn (DepositState $state): string => 'deposit.'.$state->value, DepositState::cases()),
            ...array_map(static fn (CancellationReason $reason): string => 'reason.'.$reason->value, CancellationReason::cases()),
            'refusal.choose', 'refusal.away', 'refusal.not_movable', 'refusal.details', 'refusal.too_many',
        ];

        foreach (['en', 'fr'] as $locale) {
            self::assertSame([], array_filter($keys, static fn (string $key): bool => !$site->translator->getCatalogue($locale)->defines($key, 'phil_booking')));
        }
    }
}
