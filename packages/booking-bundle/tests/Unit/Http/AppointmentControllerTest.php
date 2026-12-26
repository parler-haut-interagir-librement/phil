<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Http;

use Phil\BookingBundle\Application\GuestLinks;
use Phil\BookingBundle\Domain\CancellationReason;
use Phil\BookingBundle\Domain\DepositState;
use Phil\BookingBundle\Domain\Event\AppointmentCancelled;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Infrastructure\Http\AppointmentController;
use Phil\BookingBundle\Infrastructure\Http\Pages;
use Phil\BookingBundle\Tests\Fixture\Site;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\ReservationBundle\Domain\Status\ReservationStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(AppointmentController::class)]
#[CoversClass(Pages::class)]
final class AppointmentControllerTest extends TestCase
{
    private Site $site;

    private World $world;

    protected function setUp(): void
    {
        $this->site = new Site();
        $this->world = $this->site->world;
    }

    public function testTheConfirmation(): void
    {
        $booked = $this->book(name: 'Ada <b>');
        $response = $this->show($booked);
        $page = Site::crawl($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Your appointment is booked – Consultation', $page->filter('title')->text());
        self::assertSame('Your appointment is booked', $page->filter('[role=status]')->text());
        self::assertSame('Ada <b>', $page->filter('dd')->eq(1)->text());
        self::assertSame(['2027-03-03T10:00:00-05:00', '2027-03-03T10:30:00-05:00'], $page->filter('time')->each(static fn (Crawler $time): ?string => $time->attr('datetime')));
        self::assertCount(0, $page->filter('[role=alert], dd b'));
        self::assertCount(1, $page->filter('a[href$="/appointment.ics"]'));
        self::assertCount(1, $page->filter('a[href$="/move"]'));
        self::assertSame(['', 'schedule_conflict', 'no_longer_needed', 'found_elsewhere', 'unavailable', 'other'], $page->filter('option')->each(static fn (Crawler $option): ?string => $option->attr('value')));
        self::assertStringNotContainsString('The notice is past', $page->text());
    }

    public function testAnAddressForgedOpensNothing(): void
    {
        $booked = $this->book();
        $this->expectException(NotFoundHttpException::class);

        $this->site->get('/appointment/'.$booked->reservation.'/'.str_repeat('0', 64));
    }

    public function testAnAppointmentPurgedOpensNothing(): void
    {
        $booked = $this->book();
        $this->world->guests->remove($booked);
        $this->expectException(NotFoundHttpException::class);

        $this->show($booked);
    }

    public function testAReservationDeletedOpensNothing(): void
    {
        $booked = $this->book();
        $this->world->entityManager->getConnection()->executeStatement('DELETE FROM phil_reservation');
        $this->world->entityManager->clear();
        $this->expectException(NotFoundHttpException::class);

        $this->show($booked);
    }

    public function testADepositToPay(): void
    {
        $held = $this->book('coaching');
        $page = Site::crawl($this->show($held));

        self::assertSame('Your appointment waits for its deposit', $page->filter('[role=status]')->text());
        self::assertStringContainsString('CA$20.00 – to pay', $page->filter('dl')->text());
        self::assertStringContainsString('The time is kept for you until Mar 1, 2027', $page->text());
        self::assertCount(1, $page->filter('form[action$="/pay"]'));
        self::assertCount(1, $page->filter('form[action$="/cancel"]'));
        self::assertCount(0, $page->filter('a[href$="/appointment.ics"], a[href$="/move"]'));

        $response = $this->site->post($this->site->addresses->appointment($held->reservation, GuestLinks::PAY));
        self::assertSame([303, 'https://pay.example/booking-deposit-'.$held->reservation], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame($this->site->addresses->appointment($held->reservation), $this->world->deposits->asked[0][1]);

        $this->world->clock->modify('+15 minutes');
        $expired = Site::crawl($this->show($held));
        self::assertSame('This appointment was not booked in time', $expired->filter('[role=status]')->text());
        self::assertCount(0, $expired->filter('form, a'));

        $refused = $this->site->post($this->site->addresses->appointment($held->reservation, GuestLinks::PAY));
        self::assertSame(422, $refused->getStatusCode());
        self::assertSame('This appointment is already cancelled, or was not booked in time.', Site::crawl($refused)->filter('[role=alert]')->text());
    }

    public function testThePolicyOnceTheNoticeIsPast(): void
    {
        $this->world->packages->sell('user-1', 1, World::dollars('60.00'));
        $fee = $this->book();
        $deposit = $this->book('coaching', '2027-03-03 11:00');
        $this->world->bookings->depositPaid($deposit->reservation);
        $package = $this->world->bookings->book('consultation', World::at('2027-03-03 13:00'), World::guest(), holder: 'user-1', package: $this->world->packages->of('user-1')[0]->id);
        $this->world->travel('2027-03-02 13:00:01');

        self::assertStringContainsString('The notice is past: cancelling costs CA$25.00.', Site::crawl($this->show($fee))->text());
        self::assertStringContainsString('The notice is past: the deposit is kept.', Site::crawl($this->show($deposit))->text());
        self::assertStringContainsString('The notice is past: the prepaid session is not given back.', Site::crawl($this->show($package))->text());
        self::assertCount(0, Site::crawl($this->show($fee))->filter('a[href$="/move"]'));
        self::assertCount(1, Site::crawl($this->show($fee))->filter('form[action$="/cancel"]'));

        $this->world->travel('2027-03-03 10:00');
        self::assertCount(0, Site::crawl($this->show($fee))->filter('form'));
        $this->world->clock->modify('-1 second');
        self::assertCount(1, Site::crawl($this->show($fee))->filter('form'));
    }

    public function testATypeNeitherCancelledNorMovedOnline(): void
    {
        $booked = $this->book('firm');
        self::assertCount(0, Site::crawl($this->show($booked))->filter('form, a[href$="/move"]'));

        $cancel = $this->cancel($booked, 'other');
        self::assertSame(422, $cancel->getStatusCode());
        self::assertSame('This appointment is not cancelled online: contact us.', Site::crawl($cancel)->filter('[role=alert]')->text());
        $move = $this->move($booked);
        self::assertSame(422, $move->getStatusCode());
        self::assertSame('This appointment is no longer moved online: contact us.', Site::crawl($move)->filter('[role=alert]')->text());
    }

    /**
     * @return iterable<string, array{?string, ?CancellationReason}>
     */
    public static function reasons(): iterable
    {
        yield 'a reason' => ['found_elsewhere', CancellationReason::FoundElsewhere];
        yield 'no reason' => ['', null];
        yield 'none sent' => [null, null];
        yield 'an unknown one' => ['<script>', null];
    }

    #[DataProvider('reasons')]
    public function testACancellation(?string $sent, ?CancellationReason $reason): void
    {
        $booked = $this->book();
        $response = $this->cancel($booked, $sent);

        self::assertSame([303, $this->site->addresses->appointment($booked->reservation)], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertEquals([new AppointmentCancelled($booked->reservation, 'consultation', false, $reason)], $this->world->dispatcher->of(AppointmentCancelled::class));
        $page = Site::crawl($this->show($booked));
        self::assertSame('This appointment is cancelled', $page->filter('[role=status]')->text());
        self::assertCount(0, $page->filter('form, a'));
        self::assertSame(422, $this->cancel($booked, $sent)->getStatusCode());
    }

    public function testASecondClickAtTheSameInstantShowsHowItStands(): void
    {
        $cancelled = $this->book();
        // Another process changed the rows after this one read them.
        $this->world->entityManager->getConnection()->executeStatement('UPDATE phil_reservation SET version = version + 1');
        $response = $this->cancel($cancelled, null);

        self::assertSame([303, $this->site->addresses->appointment($cancelled->reservation)], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame([], $this->world->dispatcher->of(AppointmentCancelled::class));
    }

    public function testTwoMovesAtTheSameInstantShowHowItStands(): void
    {
        $moved = $this->book();
        $this->world->entityManager->getConnection()->executeStatement('UPDATE phil_reservation SET version = version + 1');
        $response = $this->move($moved, '2027-03-04 14:00');

        self::assertSame([303, $this->site->addresses->appointment($moved->reservation)], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    public function testTheStartsToMoveTo(): void
    {
        $booked = $this->book(minutes: 60);
        $response = $this->site->get($this->site->addresses->appointment($booked->reservation, GuestLinks::MOVE).'?from=2027-03-04');
        $page = Site::crawl($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('It is now on Wednesday, March 3, 2027', $page->filter('main')->text());
        self::assertCount(8 * 7, $page->filter('button[name=start]'));
        self::assertSame((string) World::at('2027-03-04 09:00')->getTimestamp(), $page->filter('button')->attr('value'));
        self::assertStringStartsWith('Move to Thursday, March 4, 2027', (string) $page->filter('button')->attr('aria-label'));
        self::assertStringEndsWith('/move?from=2027-03-04', (string) $page->filter('form')->attr('action'));
        self::assertStringEndsWith('/move?from=2027-03-11', (string) $page->filter('a[rel=next]')->attr('href'));
    }

    public function testAMove(): void
    {
        $booked = $this->book();
        $response = $this->move($booked, '2027-03-04 14:00');

        self::assertSame([303, $this->site->addresses->appointment($booked->reservation)], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertEquals(World::at('2027-03-04 14:00'), $this->world->reservation($booked->reservation)->interval()->start);
    }

    public function testAMoveRefusedListsTheStartsAgain(): void
    {
        $booked = $this->book();
        $this->book(start: '2027-03-04 14:00');
        $taken = $this->move($booked, '2027-03-04 14:00');
        self::assertSame(422, $taken->getStatusCode());
        self::assertCount(1, Site::crawl($taken)->filter('[role=alert]'));
        self::assertGreaterThan(0, Site::crawl($taken)->filter('button[name=start]')->count());

        foreach (['2027-03-01 06:00', '2028-04-20 10:00'] as $start) {
            $refused = $this->move($booked, $start);
            self::assertSame(422, $refused->getStatusCode());
            self::assertSame('This time cannot be booked. Choose another one.', Site::crawl($refused)->filter('[role=alert]')->text());
        }

        self::assertSame(200, $this->site->post($this->site->addresses->appointment($booked->reservation, GuestLinks::MOVE), ['start' => 'x'])->getStatusCode());
        self::assertSame(200, $this->site->get($this->site->addresses->appointment($booked->reservation, GuestLinks::MOVE).'?start='.World::at('2027-03-04 15:00')->getTimestamp())->getStatusCode());
        self::assertEquals(World::at('2027-03-03 10:00'), $this->world->reservation($booked->reservation)->interval()->start);
    }

    public function testALengthNoLongerOfferedListsTheFirstOne(): void
    {
        $booked = $this->book(minutes: 60);
        $this->world->entityManager->getConnection()->executeStatement("UPDATE phil_reservation SET ends_at = '2027-03-03 15:45:00'");
        $this->world->entityManager->clear();

        self::assertCount(16 * 7, Site::crawl($this->site->get($this->site->addresses->appointment($booked->reservation, GuestLinks::MOVE).'?from=2027-03-04'))->filter('button[name=start]'));
    }

    public function testAMoveOnTheLastSecondOfTheNotice(): void
    {
        $booked = $this->book();
        $this->world->travel('2027-03-02 10:00');
        self::assertCount(1, Site::crawl($this->show($booked))->filter('a[href$="/move"]'));
        $this->world->clock->modify('+1 second');
        self::assertSame(422, $this->move($booked)->getStatusCode());
    }

    public function testAnAppointmentWithoutANoticeIsMovedUntilItStarts(): void
    {
        $booked = $this->book('intake');
        $this->world->travel('2027-03-03 09:59:59');
        self::assertCount(1, Site::crawl($this->show($booked))->filter('a[href$="/move"]'));
        $this->world->clock->modify('+1 second');
        self::assertCount(0, Site::crawl($this->show($booked))->filter('a[href$="/move"]'));
    }

    public function testAnInactiveResourceMovesNothing(): void
    {
        $booked = $this->book();
        $this->world->anne->activate(false);
        $this->expectException(NotFoundHttpException::class);

        $this->move($booked);
    }

    public function testTheCalendarFollowsTheAppointment(): void
    {
        $booked = $this->book();
        $response = $this->calendar($booked);

        self::assertSame(['text/calendar; charset=UTF-8', 'attachment; filename=appointment.ics', 'no-store, private'], [$response->headers->get('Content-Type'), $response->headers->get('Content-Disposition'), $response->headers->get('Cache-Control')]);
        self::assertStringContainsString("SUMMARY:Consultation\r\n", (string) $response->getContent());
        self::assertStringContainsString('DTSTAMP:20270301T120000Z', (string) $response->getContent());
        self::assertStringContainsString('STATUS:CONFIRMED', (string) $response->getContent());
        self::assertStringContainsString($this->site->addresses->appointment($booked->reservation), str_replace("\r\n ", '', (string) $response->getContent()));
        $sequences = [$this->sequence($booked)];

        $this->move($booked, '2027-03-04 14:00');
        self::assertStringContainsString('DTSTART:20270304T190000Z', (string) $this->calendar($booked)->getContent());
        $sequences[] = $this->sequence($booked);
        $this->move($booked, '2027-03-04 15:00');
        $sequences[] = $this->sequence($booked);

        // Without a reason, the row itself does not change.
        $this->cancel($booked, null);
        self::assertStringContainsString('STATUS:CANCELLED', (string) $this->calendar($booked)->getContent());
        $sequences[] = $this->sequence($booked);

        self::assertSame([$sequences[0], $sequences[0] + 1, $sequences[0] + 2, $sequences[0] + 3], $sequences);
    }

    public function testAnAppointmentNotBookedHasNoCalendar(): void
    {
        $held = $this->book('coaching');
        $this->assertNoCalendar($held);
        $this->world->clock->modify('+15 minutes');
        $this->world->reservations->expireHolds();
        self::assertSame(ReservationStatus::Expired, $this->world->reservation($held->reservation)->status());
        $this->assertNoCalendar($held);
    }

    public function testADepositPaidOrGivenBackIsShown(): void
    {
        $paid = $this->book('coaching');
        $this->world->bookings->depositPaid($paid->reservation);
        $page = Site::crawl($this->show($paid));
        self::assertStringContainsString('CA$20.00 – paid', $page->text());
        self::assertCount(0, $page->filter('form[action$="/pay"]'));

        $this->cancel($paid, null);
        self::assertSame(DepositState::Refunded, $paid->depositState());
        self::assertStringContainsString('CA$20.00 – given back', Site::crawl($this->show($paid))->text());
    }

    public function testAnAppointmentOfATypeWithoutAPageOpensNothing(): void
    {
        $booked = $this->book();
        $this->world->entityManager->getConnection()->executeStatement("UPDATE phil_booking_appointment SET type = 'gone'");
        $this->world->entityManager->clear();
        $this->expectException(NotFoundHttpException::class);

        $this->show($booked);
    }

    private function book(string $type = 'consultation', string $start = '2027-03-03 10:00', ?int $minutes = null, string $name = 'Ada'): GuestAppointment
    {
        return $this->world->bookings->book($type, World::at($start), World::guest($name), $minutes);
    }

    private function show(GuestAppointment $appointment): Response
    {
        return $this->site->get($this->site->addresses->appointment($appointment->reservation));
    }

    private function cancel(GuestAppointment $appointment, ?string $reason): Response
    {
        return $this->site->post($this->site->addresses->appointment($appointment->reservation, GuestLinks::CANCEL), null === $reason ? [] : ['reason' => $reason]);
    }

    private function move(GuestAppointment $appointment, string $start = '2027-03-04 14:00'): Response
    {
        return $this->site->post($this->site->addresses->appointment($appointment->reservation, GuestLinks::MOVE), ['start' => (string) World::at($start)->getTimestamp()]);
    }

    private function calendar(GuestAppointment $appointment): Response
    {
        return $this->site->get($this->site->addresses->appointment($appointment->reservation, GuestLinks::CALENDAR));
    }

    private function sequence(GuestAppointment $appointment): int
    {
        self::assertSame(1, preg_match('/SEQUENCE:(\d+)/', (string) $this->calendar($appointment)->getContent(), $found));

        return (int) $found[1];
    }

    private function assertNoCalendar(GuestAppointment $appointment): void
    {
        try {
            $this->calendar($appointment);
            self::fail('Nothing is booked.');
        } catch (NotFoundHttpException $notFoundHttpException) {
            self::assertSame('The appointment was not booked.', $notFoundHttpException->getMessage());
        }
    }
}
