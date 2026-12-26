<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Http;

use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use Phil\BookingBundle\Domain\ProposalStatus;
use Phil\BookingBundle\Infrastructure\Http\ProposalController;
use Phil\BookingBundle\Tests\Fixture\Site;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\FormsBundle\Domain\Model\Form;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(ProposalController::class)]
final class ProposalControllerTest extends TestCase
{
    private Site $site;

    private World $world;

    protected function setUp(): void
    {
        $this->site = new Site();
        $this->world = $this->site->world;
    }

    public function testTheTimesProposed(): void
    {
        $proposal = $this->propose();
        $response = $this->site->get($this->site->addresses->proposal($proposal));
        $page = Site::crawl($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([(string) World::at('2027-03-03 10:00')->getTimestamp(), (string) World::at('2027-03-03 11:00')->getTimestamp()], $page->filter('input[type=radio]')->each(static fn (Crawler $input): ?string => $input->attr('value')));
        self::assertSame('Times proposed, for 60 minutes (America/Toronto)', $page->filter('legend')->text());
        self::assertStringContainsString('before March 2, 2027', $page->filter('main')->text());
        self::assertCount(0, $page->filter('[checked], [role=alert], select'));
    }

    public function testAnAnswerBooksOnce(): void
    {
        $proposal = $this->propose();
        $this->site->signedIn->holder = 'user-1';
        $this->world->packages->sell('user-1', 3, World::dollars('60.00'));
        self::assertCount(0, Site::crawl($this->site->get($this->site->addresses->proposal($proposal)))->filter('select'));
        $response = $this->answer($proposal, '2027-03-03 11:00', 'fr');
        $id = $proposal->reservation();

        self::assertNotNull($id);
        self::assertSame([303, $this->site->addresses->appointment($id)], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame(['Ada', 'fr'], [$this->world->bookings->get($id)->name, $this->world->bookings->get($id)->locale]);

        $closed = $this->site->get($this->site->addresses->proposal($proposal));
        self::assertSame(410, $closed->getStatusCode());
        self::assertStringContainsString('These times were already answered, or are no longer proposed.', (string) $closed->getContent());
    }

    public function testAProposalExpires(): void
    {
        $proposal = $this->propose();
        $this->world->travel('2027-03-02 10:00');

        self::assertSame(410, $this->site->get($this->site->addresses->proposal($proposal))->getStatusCode());
    }

    public function testATimeTakenIsRefusedAndNoLongerOffered(): void
    {
        $proposal = $this->propose();
        $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest('Bob'), 60);
        $response = $this->answer($proposal, '2027-03-03 10:00');
        $page = Site::crawl($response);

        self::assertSame(422, $response->getStatusCode());
        self::assertCount(1, $page->filter('[role=alert]'));
        self::assertCount(1, $page->filter('input[type=radio]'));
        self::assertSame('Ada', $page->filter('input[autocomplete=name]')->attr('value'));
        self::assertSame(ProposalStatus::Open, $proposal->status());

        $this->world->bookings->book('consultation', World::at('2027-03-03 11:00'), World::guest('Bob'), 60);
        self::assertStringContainsString('None of the times proposed is free any more.', (string) $this->site->get($this->site->addresses->proposal($proposal))->getContent());
    }

    public function testATimeIsChosenAmongThoseProposed(): void
    {
        $proposal = $this->propose();
        $none = $this->site->post($this->site->addresses->proposal($proposal), Site::booking());
        self::assertSame([422, 'Choose one of the times proposed.'], [$none->getStatusCode(), Site::crawl($none)->filter('[role=alert]')->text()]);

        $other = $this->answer($proposal, '2027-03-03 14:00');
        self::assertSame([422, 'This time cannot be booked. Choose another one.'], [$other->getStatusCode(), Site::crawl($other)->filter('[role=alert]')->text()]);

        $incomplete = $this->site->post($this->site->addresses->proposal($proposal), Site::booking(['name' => '']) + ['start' => (string) World::at('2027-03-03 11:00')->getTimestamp()]);
        self::assertSame(422, $incomplete->getStatusCode());
        self::assertCount(0, Site::crawl($incomplete)->filter('[role=alert]'));
        self::assertSame((string) World::at('2027-03-03 11:00')->getTimestamp(), Site::crawl($incomplete)->filter('input[checked]')->attr('value'));
        self::assertSame(0, $this->world->count(GuestAppointment::TABLE));
    }

    public function testAnAddressForgedOpensNothing(): void
    {
        $proposal = $this->propose();
        $this->expectException(NotFoundHttpException::class);

        $this->site->get('/proposal/'.$proposal->id.'/'.str_repeat('0', 64));
    }

    public function testAProposalPurgedOpensNothing(): void
    {
        $address = $this->site->addresses->proposal($this->propose());
        $this->world->entityManager->getConnection()->executeStatement('DELETE FROM phil_booking_proposal');
        $this->world->entityManager->clear();
        $this->expectException(NotFoundHttpException::class);

        $this->site->get($address);
    }

    public function testAnInactiveResourceTakesNoAnswer(): void
    {
        $proposal = $this->propose();
        $this->world->anne->activate(false);
        $this->expectException(NotFoundHttpException::class);

        $this->site->get($this->site->addresses->proposal($proposal));
    }

    public function testTheQuestionsAreAskedUnlessTheyAreClosed(): void
    {
        $proposal = $this->propose('intake', 30);
        $address = $this->site->addresses->proposal($proposal);
        $chosen = ['start' => (string) World::at('2027-03-03 10:00')->getTimestamp()];
        self::assertSame(422, $this->site->post($address, Site::booking(['answers' => ['goal' => '']]) + $chosen)->getStatusCode());
        $refused = $this->site->post($address, Site::booking(['answers' => ['goal' => 'Sleep', 'site' => 'ftp://x']]) + $chosen);
        self::assertSame([422, 1], [$refused->getStatusCode(), Site::crawl($refused)->filter('form li')->count()]);

        $form = $this->site->forms->byKey('intake');
        self::assertInstanceOf(Form::class, $form);
        $form->close();
        $closed = $this->site->get($address);
        self::assertSame(404, $closed->getStatusCode());
        self::assertStringContainsString('This appointment is not booked online at the moment', (string) $closed->getContent());

        $form->open();
        self::assertSame(303, $this->site->post($address, Site::booking(['answers' => ['goal' => 'Sleep']]) + $chosen)->getStatusCode());
        self::assertSame('Sleep', $this->site->forms->entries($form)[0]->values['goal'] ?? null);
    }

    public function testANetworkAnswersSoManyTimes(): void
    {
        $site = new Site($this->world, limit: 1);
        $address = $site->addresses->proposal($this->propose());
        $fields = Site::booking() + ['start' => (string) World::at('2027-03-03 14:00')->getTimestamp()];
        self::assertSame(422, $site->post($address, Site::booking())->getStatusCode());
        self::assertSame(422, $site->post($address, $fields)->getStatusCode());
        $response = $site->post($address, $fields);

        self::assertSame(429, $response->getStatusCode());
        self::assertStringEndsWith(' GMT', (string) $response->headers->get('Retry-After'));
        self::assertStringContainsString('Too many bookings from your network.', Site::crawl($response)->filter('[role=alert]')->text());
    }

    public function testAProposalOfATypeWithoutAPageOpensNothing(): void
    {
        $address = $this->site->addresses->proposal($this->propose());
        $this->world->entityManager->getConnection()->executeStatement("UPDATE phil_booking_proposal SET type = 'gone'");
        $this->world->entityManager->clear();
        $this->expectException(NotFoundHttpException::class);

        $this->site->get($address);
    }

    private function propose(string $type = 'consultation', int $minutes = 60): TimeProposal
    {
        return $this->world->invitations->propose($type, [World::at('2027-03-03 10:00'), World::at('2027-03-03 11:00')], World::at('2027-03-02 10:00'), $minutes);
    }

    private function answer(TimeProposal $proposal, string $start, string $locale = 'en'): Response
    {
        return $this->site->post($this->site->addresses->proposal($proposal), Site::booking() + ['start' => (string) World::at($start)->getTimestamp()], $locale);
    }
}
