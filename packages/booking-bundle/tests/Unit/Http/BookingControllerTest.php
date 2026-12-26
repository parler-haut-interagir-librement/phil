<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Http;

use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\ValueObject\AwayPeriod;
use Phil\BookingBundle\Infrastructure\Form\GuestBookingType;
use Phil\BookingBundle\Infrastructure\Forms\FormQuestions;
use Phil\BookingBundle\Infrastructure\Http\BookingController;
use Phil\BookingBundle\Infrastructure\Http\GuestForms;
use Phil\BookingBundle\Infrastructure\Http\Pages;
use Phil\BookingBundle\Infrastructure\Http\Refusals;
use Phil\BookingBundle\Tests\Fixture\Site;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(BookingController::class)]
#[CoversClass(GuestForms::class)]
#[CoversClass(GuestBookingType::class)]
#[CoversClass(FormQuestions::class)]
#[CoversClass(Pages::class)]
#[CoversClass(Refusals::class)]
final class BookingControllerTest extends TestCase
{
    private Site $site;

    private World $world;

    protected function setUp(): void
    {
        $this->site = new Site();
        $this->world = $this->site->world;
    }

    public function testTheFreeStartsOfAWeek(): void
    {
        $response = $this->site->get('/consultation');
        $page = Site::crawl($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Consultation', $page->filter('h1')->text());
        self::assertSame('30 minutes', $page->filter('a[aria-current]')->text());
        self::assertSame('The times are those of America/Toronto.', $page->filter('h2 + p')->text());
        self::assertCount(7, $page->filter('h3'));
        self::assertStringContainsString('Monday, March 1, 2027', $page->filter('h3')->text());
        self::assertSame('/consultation?minutes=30&start='.World::at('2027-03-01 09:00')->getTimestamp(), $page->filter('h3 + ul a')->attr('href'));
        self::assertSame('/consultation?minutes=30&from=2027-03-08', $page->filter('a[rel=next]')->attr('href'));
        self::assertCount(0, $page->filter('a[rel=prev]'));
        self::assertStringContainsString('at no cost up to 24 hours before', $page->filter('section')->text());
        self::assertStringContainsString('CA$25.00', $page->filter('section')->text());
        self::assertStringContainsString('CA$40.00', $page->filter('section')->text());
    }

    public function testTheWeekAndTheLengthAsked(): void
    {
        $page = Site::crawl($this->site->get('/consultation', ['from' => '2027-03-10', 'minutes' => '60']));

        self::assertSame('60 minutes', $page->filter('a[aria-current]')->text());
        self::assertSame('/consultation?minutes=60&from=2027-03-03', $page->filter('a[rel=prev]')->attr('href'));
        self::assertStringContainsString('Wednesday, March 10, 2027', $page->filter('h3')->text());
        self::assertSame('30 minutes', Site::crawl($this->site->get('/consultation', ['minutes' => '45']))->filter('a[aria-current]')->text());
    }

    public function testThePageInFrench(): void
    {
        $page = Site::crawl($this->site->get('/consultation', locale: 'fr'));

        self::assertSame('fr', $page->filter('html')->attr('lang'));
        self::assertStringContainsString('lundi 1 mars 2027', $page->filter('h3')->text());
    }

    public function testTheHeadersOfAPage(): void
    {
        $headers = $this->site->get('/consultation')->headers;
        self::assertSame(["frame-ancestors 'self'", 'no-store, private', 'same-origin', 'noindex'], [$headers->get('Content-Security-Policy'), $headers->get('Cache-Control'), $headers->get('Referrer-Policy'), $headers->get('X-Robots-Tag')]);

        $framed = new Site($this->world, ['https://a.example', 'https://*.b.example'])->get('/consultation')->headers;
        self::assertSame("frame-ancestors 'self' https://a.example https://*.b.example", $framed->get('Content-Security-Policy'));
    }

    public function testAnUnknownTypeHasNoPage(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->site->get('/other');
    }

    public function testAnInactiveResourceListsNothing(): void
    {
        $this->world->anne->activate(false);

        $this->expectException(NotFoundHttpException::class);
        $this->site->get('/consultation');
    }

    public function testAnInactiveResourceBooksNothing(): void
    {
        $this->world->anne->activate(false);

        $this->expectException(NotFoundHttpException::class);
        $this->site->post($this->address('2027-03-03 10:00'), Site::booking());
    }

    public function testTheFormOfAStart(): void
    {
        $page = Site::crawl($this->site->get($this->address('2027-03-03 10:00')));

        self::assertSame('Consultation', $page->filter('title')->text());
        self::assertStringContainsString('Wednesday, March 3, 2027', $page->filter('main strong')->text());
        self::assertSame('2027-03-03T10:00:00-05:00', $page->filter('main strong time')->attr('datetime'));
        self::assertSame('/consultation?minutes=30&from=2027-03-03', $page->filter('main p a')->attr('href'));
        self::assertSame(['name', 'email'], $page->filter('input[required]')->each(static fn (Crawler $input): ?string => $input->attr('autocomplete')));
        self::assertSame(['120', '254', '1000'], $page->filter('[maxlength]')->each(static fn (Crawler $input): ?string => $input->attr('maxlength')));
        self::assertSame('4', $page->filter('textarea')->attr('rows'));
        self::assertNull($page->filter('textarea')->attr('required'));
        self::assertStringContainsString('Only used for this appointment.', $page->filter('form')->text());
        self::assertSame('Book the appointment', $page->filter('button')->text());
        self::assertSame('Continue to the deposit', Site::crawl($this->site->get($this->address('2027-03-03 10:00', 'coaching')))->filter('button')->text());
        self::assertCount(0, $page->filter('[role=alert], select'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function noStarts(): iterable
    {
        yield 'zero' => ['0'];
        yield 'negative' => ['-1'];
        yield 'text' => ['1804086000x'];
        yield 'a line before' => ["\n1804086000"];
        yield 'the year 2100' => ['4102444800'];
        yield 'eleven digits' => ['18040860000'];
        yield 'past what is listed' => ['1900000000'];
    }

    #[DataProvider('noStarts')]
    public function testAnAddressWithoutAStartListsTheWeek(string $start): void
    {
        self::assertCount(1, Site::crawl($this->site->get('/consultation', ['start' => $start]))->filter('nav a[rel=next]'));
    }

    public function testTheLatestStartRead(): void
    {
        self::assertSame(4_102_444_799, BookingController::start('4102444799')?->getTimestamp());
        self::assertSame(1, BookingController::start('1')?->getTimestamp());
        self::assertNull(BookingController::start('4102444800'));
    }

    public function testABookingLeadsToItsPage(): void
    {
        $response = $this->site->post($this->address('2027-03-03 10:00', minutes: 60), Site::booking(['name' => 'Ada <b>', 'note' => 'Ring & wait']), 'fr');
        $booked = $this->booked();

        self::assertSame(303, $response->getStatusCode());
        self::assertSame($this->site->addresses->appointment($booked->reservation), $response->headers->get('Location'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame(['Ada <b>', 'ada@example.org', 'Ring & wait', 'fr'], [$booked->name, $booked->email, $booked->note, $booked->locale]);
        self::assertEquals(World::at('2027-03-03 11:00'), $booked->endsAt());
    }

    public function testAnIncompleteFormIsShownAgain(): void
    {
        $response = $this->site->post($this->address('2027-03-03 10:00'), Site::booking(['name' => '', 'email' => 'ada', 'note' => str_repeat('a', 1_001)]));
        $page = Site::crawl($response);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('Error: Consultation', $page->filter('title')->text());
        self::assertCount(3, $page->filter('form ul li'));
        self::assertSame('ada', $page->filter('input[type=email]')->attr('value'));
        self::assertSame(422, $this->site->post($this->address('2027-03-03 10:00'), Site::booking(['name' => str_repeat('a', 121)]))->getStatusCode());
        self::assertSame(422, $this->site->post($this->address('2027-03-03 10:00'), Site::booking(['email' => str_repeat('a', 60).'@'.str_repeat('b.', 100).'ca']))->getStatusCode());
        self::assertSame(422, $this->site->post($this->address('2027-03-03 10:00'), Site::booking(['email' => '']))->getStatusCode());
        self::assertSame(422, $this->site->post($this->address('2027-03-03 10:00'), Site::booking(['_token' => 'another']))->getStatusCode());
        self::assertSame(0, $this->world->count(GuestAppointment::TABLE));
    }

    public function testALineBreakOfTheNoteCountsAsInTheBrowser(): void
    {
        $response = $this->site->post($this->address('2027-03-03 10:00'), Site::booking(['note' => str_repeat("a\r\n", 499).'aa']));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame(1_000, mb_strlen((string) $this->booked()->note));
    }

    public function testAnAddressTheMailNeverTakesIsRefused(): void
    {
        $response = $this->site->post($this->address('2027-03-03 10:00'), Site::booking(['email' => str_repeat('a', 65).'@example.org']));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('Check the name, the address and the note.', Site::crawl($response)->filter('[role=alert]')->text());
    }

    public function testATimeJustTakenKeepsWhatWasTyped(): void
    {
        $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest('Bob'));
        $response = $this->site->post($this->address('2027-03-03 10:00'), Site::booking(['name' => 'Ada <b>']));
        $page = Site::crawl($response);

        self::assertSame(422, $response->getStatusCode());
        self::assertNotSame('', $page->filter('[role=alert] p')->text());
        self::assertSame('Ada <b>', $page->filter('input[autocomplete=name]')->attr('value'));
    }

    public function testWhyATimeAwayIsRefused(): void
    {
        $interval = new Interval(World::at('2027-03-03 10:00'), World::at('2027-03-03 11:00'));
        $this->world->away->periods = [new AwayPeriod($interval, 'See <Bob>')];
        self::assertSame(['Nobody is there at this time. Choose another one.', 'See <Bob>'], $this->refusals('2027-03-03 10:00'));

        $this->world->away->periods = [new AwayPeriod($interval)];
        self::assertSame(['This time cannot be booked. Choose another one.'], $this->refusals('2027-03-03 10:00'));
        self::assertSame(['This time cannot be booked. Choose another one.'], $this->refusals('2027-03-03 11:10'));
        self::assertSame(['Cette heure ne peut pas être réservée. Choisissez-en une autre.'], $this->refusals('2027-03-01 06:30', 'fr'));
    }

    public function testAPrivateTypeOpensByItsLinkOnly(): void
    {
        $closed = $this->site->get('/private');
        self::assertSame(404, $closed->getStatusCode());
        self::assertStringContainsString('This link has expired or was already used.', (string) $closed->getContent());

        $link = $this->world->invitations->link('private', World::at('2027-03-10 00:00'));
        $address = $this->site->addresses->privatePage($link);
        $page = Site::crawl($this->site->get($address));
        $form = (string) $page->filter('h3 + ul a')->attr('href');
        self::assertStringContainsString('link='.$link->id, $form);
        self::assertStringContainsString('signature=', $form);

        self::assertSame(303, $this->site->post($form, Site::booking())->getStatusCode());
        self::assertSame($link->id, $this->booked()->link());
        self::assertSame(404, $this->site->get($address)->getStatusCode());
        self::assertSame(404, $this->site->get($form)->getStatusCode());
    }

    public function testALinkForgedOrOfAnotherTypeOpensNothing(): void
    {
        $link = $this->world->invitations->link('private', World::at('2027-03-10 00:00'));
        $other = $this->world->invitations->link('consultation', World::at('2027-03-10 00:00'));
        parse_str((string) parse_url($this->site->addresses->privatePage($other), \PHP_URL_QUERY), $query);

        self::assertSame(404, $this->site->get('/private', ['link' => $link->id, 'signature' => str_repeat('0', 64)])->getStatusCode());
        self::assertSame(404, $this->site->get('/private', ['link' => $link->id])->getStatusCode());
        self::assertSame(404, $this->site->get('/private', ['link' => $query['link'] ?? null, 'signature' => $query['signature'] ?? null])->getStatusCode());
    }

    public function testTheQuestionsOfATypeAreAsked(): void
    {
        $page = Site::crawl($this->site->get($this->address('2027-03-03 10:00', 'intake')));
        self::assertStringContainsString('Your goal', $page->filter('form')->text());

        $this->site->signedIn->holder = 'user-1';
        $response = $this->site->post($this->address('2027-03-03 10:00', 'intake'), Site::booking(['answers' => ['goal' => 'Sleep', 'site' => '']]));
        self::assertSame(303, $response->getStatusCode());
        $entry = $this->site->forms->entry((string) $this->booked()->entry());
        self::assertSame('Sleep', $entry?->values['goal'] ?? null);
        self::assertSame('user-1', $entry->subject);
        self::assertSame('user-1', $this->world->reservation($this->booked()->reservation)->holder());
    }

    public function testAnAnswerRefusedIsShownOnItsQuestion(): void
    {
        $response = $this->site->post($this->address('2027-03-03 10:00', 'intake'), Site::booking(['answers' => ['goal' => 'Sleep', 'site' => 'ftp://x']]));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(0, $this->world->count(GuestAppointment::TABLE));
        self::assertGreaterThan(0, Site::crawl($response)->filter('form li')->count());
        self::assertTrue($this->world->appointments->isFree('intake', World::at('2027-03-03 10:00')));
    }

    public function testClosedQuestionsCloseTheirType(): void
    {
        $form = $this->site->forms->byKey('intake');
        self::assertInstanceOf(Form::class, $form);
        $form->close();

        self::assertSame(200, $this->site->get('/intake')->getStatusCode());
        $response = $this->site->get($this->address('2027-03-03 10:00', 'intake'));
        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('This appointment is not booked online at the moment: contact us.', (string) $response->getContent());
    }

    public function testThePackagesOfThePersonSignedInPay(): void
    {
        $package = $this->world->packages->sell('user-1', 3, World::dollars('60.00'));
        $last = $this->world->packages->sell('user-1', 1, World::dollars('60.00'), ['consultation']);
        self::assertCount(0, Site::crawl($this->site->get($this->address('2027-03-03 10:00')))->filter('select'));

        $this->site->signedIn->holder = 'user-1';
        $page = Site::crawl($this->site->get($this->address('2027-03-03 10:00')));
        self::assertCount(1, Site::crawl($this->site->get($this->address('2027-03-03 10:00', 'intake')))->filter('select[name="booking[package]"]'));
        self::assertSame(['', $package->id, $last->id], $page->filter('option')->each(static fn (Crawler $option): ?string => $option->attr('value')));
        self::assertSame(['No prepaid session', 'Package 1: 3 sessions left of 3', 'Package 2: 1 session left of 1'], $page->filter('option')->each(static fn (Crawler $option): string => $option->text()));

        self::assertSame(303, $this->site->post($this->address('2027-03-03 10:00'), Site::booking(['package' => $last->id]))->getStatusCode());
        self::assertSame($last->id, $this->booked()->package());
        self::assertSame([3, 0], [$this->world->packages->left($package), $this->world->packages->left($last)]);
    }

    public function testThePackageOfAnotherPersonSentByHandPaysNothing(): void
    {
        $this->world->packages->sell('user-1', 3, World::dollars('60.00'));
        $other = $this->world->packages->sell('user-2', 3, World::dollars('60.00'));
        $this->site->signedIn->holder = 'user-1';

        self::assertSame(422, $this->site->post($this->address('2027-03-03 10:00'), Site::booking(['package' => $other->id]))->getStatusCode());
        self::assertSame(3, $this->world->packages->left($other));
    }

    public function testANetworkBooksSoManyTimes(): void
    {
        $site = new Site($this->world, limit: 1);
        self::assertSame(422, $site->post($this->address('2027-03-03 10:00'), Site::booking(['name' => '']))->getStatusCode());
        self::assertSame(303, $site->post($this->address('2027-03-03 10:00'), Site::booking())->getStatusCode());
        $response = $site->post($this->address('2027-03-03 11:00'), Site::booking());

        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
        self::assertStringEndsWith(' GMT', (string) $response->headers->get('Retry-After'));
        self::assertSame('Too many bookings from your network. Wait a few minutes, then try again.', Site::crawl($response)->filter('[role=alert]')->text());
        self::assertSame(1, $this->world->count(GuestAppointment::TABLE));
    }

    private function address(string $start, string $type = 'consultation', int $minutes = 30): string
    {
        return '/'.$type.'?minutes='.$minutes.'&start='.World::at($start)->getTimestamp();
    }

    private function booked(): GuestAppointment
    {
        $id = $this->world->entityManager->getConnection()->fetchOne('SELECT reservation FROM phil_booking_appointment ORDER BY reservation DESC');
        self::assertIsString($id);

        return $this->world->bookings->get($id);
    }

    /**
     * @return list<string>
     */
    private function refusals(string $start, string $locale = 'en'): array
    {
        $response = $this->site->post($this->address($start), Site::booking(), $locale);
        self::assertSame(422, $response->getStatusCode());

        return $this->texts(Site::crawl($response)->filter('[role=alert] p'));
    }

    /**
     * @return list<string>
     */
    private function texts(Crawler $nodes): array
    {
        return $nodes->each(static fn (Crawler $node): string => $node->text());
    }
}
