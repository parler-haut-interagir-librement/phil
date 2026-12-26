<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\BookingBundle\Application\GuestBookings;
use Phil\BookingBundle\Application\GuestLinks;
use Phil\BookingBundle\Application\Invitations;
use Phil\BookingBundle\Application\SessionPackages;
use Phil\BookingBundle\Domain\DepositState;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Repository\GuestAppointmentRepository;
use Phil\BookingBundle\Tests\Fixture\SignedIn;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\BookingBundle\Tests\Functional\App\TestKernel;
use Phil\FormsBundle\Domain\Field\FieldType;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\Repository\FormRepository;
use Phil\FormsBundle\Domain\ValueObject\Field;
use PHPUnit\Framework\Attributes\CoversNamespace;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The booking pages in an application, with every optional bundle and with none.
 */
#[CoversNamespace('Phil\BookingBundle')]
final class BookingPagesTest extends WebTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testAnApplicationWithoutTheOptionalBundlesBooks(): void
    {
        $browser = $this->start(TestKernel::ALONE);
        $page = $browser->request('GET', '/booking/consultation');
        self::assertResponseIsSuccessful();
        self::assertCount(7, $page->filter('h3'));
        $this->send($browser, $browser->click($page->filter('h3 + ul a')->link()));

        $page = $browser->followRedirect();
        self::assertSame('Your appointment is booked', $page->filter('[role=status]')->text());
        self::assertNull($browser->getRequest()->getSession()->all()['_csrf'] ?? null);
        self::assertSame([], $browser->getCookieJar()->all(), 'no session starts');
    }

    public function testAnAppointmentFromTheChoiceToTheCancellation(): void
    {
        $browser = $this->start();
        $browser->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'fr');

        $page = $browser->request('GET', '/booking/consultation?from=2027-03-03');
        self::assertResponseHeaderSame('Content-Security-Policy', "frame-ancestors 'self' ".TestKernel::PARTNER);
        self::assertSame('fr', $page->filter('html')->attr('lang'));

        $this->send($browser, $browser->click($page->filter('h3 + ul a')->link()));
        $page = $browser->followRedirect();
        self::assertSame('Votre rendez-vous est réservé', $page->filter('[role=status]')->text());
        self::assertCount(1, $page->filter('a[href="/next"]'));
        $address = $browser->getRequest()->getUri();
        self::assertSame('fr', $this->only()->locale);

        $browser->request('GET', $address.'/appointment.ics');
        self::assertResponseHeaderSame('Content-Type', 'text/calendar; charset=UTF-8');

        $browser->request('GET', $address.'/move?from=2027-03-04');
        $browser->submit($browser->getCrawler()->filter('button[name=start]')->form());
        self::assertResponseRedirects($address, 303);
        self::assertStringContainsString('2027-03-04T09:00', (string) $browser->followRedirect()->filter('time')->attr('datetime'));

        $browser->submit($browser->getCrawler()->filter('form[action$="/cancel"] button')->form(), ['reason' => 'unavailable']);
        self::assertResponseRedirects($address, 303);
        self::assertSame('Ce rendez-vous est annulé', $browser->followRedirect()->filter('[role=status]')->text());
        self::assertSame(['appointment_cancelled', 'holder', 'unavailable'], $this->manager()->getConnection()->fetchFirstColumn('SELECT dimension_value FROM phil_analytics_counter ORDER BY dimension_value'));
    }

    public function testAFormSentFromAnotherSiteIsRefused(): void
    {
        $browser = $this->start();
        $page = $browser->request('GET', '/booking/consultation');
        $browser->setServerParameters(['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_REFERER' => 'https://evil.example/', 'HTTP_SEC_FETCH_SITE' => 'cross-site']);
        $browser->submit($browser->click($page->filter('h3 + ul a')->link())->selectButton('Book the appointment')->form(), ['booking[name]' => 'Ada', 'booking[email]' => 'ada@example.org']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->rows());
    }

    public function testADepositIsPaidThenTheAppointmentIsBooked(): void
    {
        $browser = $this->start();
        $this->send($browser, $browser->click($browser->request('GET', '/booking/coaching')->filter('h3 + ul a')->link()), 'Continue to the deposit');
        $page = $browser->followRedirect();
        self::assertSame('Your appointment waits for its deposit', $page->filter('[role=status]')->text());

        $browser->submit($page->filter('form[action$="/pay"] button')->form());
        self::assertResponseRedirects('https://pay.example/booking-deposit-'.$this->only()->reservation, 303);

        self::assertTrue($this->service(GuestBookings::class)->depositPaid($this->only()->reservation));
        self::assertSame(DepositState::Paid, $this->only()->depositState());
    }

    public function testAHoldThatExpiresIsReleasedByTheCommandOfTheReservations(): void
    {
        $browser = $this->start();
        $this->send($browser, $browser->click($browser->request('GET', '/booking/coaching')->filter('h3 + ul a')->link()), 'Continue to the deposit');
        $this->service(MockClock::class, 'clock')->modify('+16 minutes');

        self::assertSame(0, $this->command('phil:reservation:expire-holds')->getStatusCode());
        $this->manager()->clear();
        self::assertSame(DepositState::Lapsed, $this->only()->depositState());

        $this->service(MockClock::class, 'clock')->modify('+91 days');
        self::assertStringContainsString('1 appointments', $this->command('phil:booking:purge')->getDisplay());
        self::assertSame([], $this->rows());
    }

    public function testTheQuestionsAreAskedWithoutJavaScript(): void
    {
        $browser = $this->start();
        $this->service(FormRepository::class)->save(Form::create('intake', 'Intake', [Field::of('goal', 'Your goal', FieldType::Text, true)]));
        $page = $browser->click($browser->request('GET', '/booking/intake')->filter('h3 + ul a')->link());
        $this->send($browser, $page, fields: ['booking[answers][goal]' => 'Sleep better']);

        $entry = $this->only()->entry();
        self::assertNotNull($entry);
        self::assertSame('Sleep better', $this->service(FormRepository::class)->entry($entry)?->values['goal'] ?? null);
    }

    public function testAPackagePaysAndAPrivateLinkOpens(): void
    {
        $browser = $this->start();
        $this->service(SignedIn::class)->holder = 'user-1';
        $package = $this->service(SessionPackages::class)->sell('user-1', 2, World::dollars('60.00'));
        $link = $this->service(Invitations::class)->link('private', World::at('2027-03-10 00:00'));
        $browser->request('GET', '/booking/private');
        self::assertResponseStatusCodeSame(404);

        $page = $browser->request('GET', $this->service(GuestLinks::class)->privatePage($link));
        $this->send($browser, $browser->click($page->filter('h3 + ul a')->link()), fields: ['booking[package]' => $package->id]);
        self::assertSame([$package->id, $link->id], [$this->only()->package(), $this->only()->link()]);
        self::assertSame(1, $this->service(SessionPackages::class)->left($package));
    }

    public function testAProposalIsAnswered(): void
    {
        $browser = $this->start();
        $proposal = $this->service(Invitations::class)->propose('consultation', [World::at('2027-03-03 10:00'), World::at('2027-03-03 11:00')], World::at('2027-03-02 10:00'));
        $page = $browser->request('GET', $this->service(GuestLinks::class)->proposal($proposal));
        $this->send($browser, $page, fields: ['start' => (string) World::at('2027-03-03 11:00')->getTimestamp()]);

        self::assertEquals(World::at('2027-03-03 11:30'), $this->only()->endsAt());
        $browser->request('GET', $this->service(GuestLinks::class)->proposal($proposal));
        self::assertResponseStatusCodeSame(410);
    }

    private function start(string $environment = 'test'): KernelBrowser
    {
        $browser = self::createClient(['environment' => $environment]);
        $browser->disableReboot();

        $kernel = self::$kernel;
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();

        return $browser;
    }

    /**
     * @param array<string, string> $fields
     */
    private function send(KernelBrowser $browser, Crawler $page, string $button = 'submit', array $fields = []): void
    {
        $form = 'submit' === $button ? $page->filter('form button[type=submit]')->form() : $page->selectButton($button)->form();
        $browser->submit($form, ['booking[name]' => 'Ada', 'booking[email]' => 'ada@example.org', ...$fields], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        self::assertResponseStatusCodeSame(303, $browser->getCrawler()->filter('[role=alert], form ul')->text(''));
    }

    private function command(string $command): CommandTester
    {
        self::assertInstanceOf(TestKernel::class, self::$kernel);
        $tester = new CommandTester(new Application(self::$kernel)->find($command));
        $tester->execute([]);

        return $tester;
    }

    private function only(): GuestAppointment
    {
        $rows = $this->rows();
        self::assertCount(1, $rows);

        return $this->service(GuestAppointmentRepository::class)->get($rows[0]) ?? self::fail('No appointment.');
    }

    /**
     * @return list<string>
     */
    private function rows(): array
    {
        /** @var list<string> */
        return $this->manager()->getConnection()->fetchFirstColumn('SELECT reservation FROM '.GuestAppointment::TABLE);
    }

    private function manager(): EntityManagerInterface
    {
        return $this->service(EntityManagerInterface::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class, ?string $id = null): object
    {
        $service = self::getContainer()->get($id ?? $class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
