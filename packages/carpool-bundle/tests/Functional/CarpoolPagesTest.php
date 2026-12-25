<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CarpoolBundle\Application\CarpoolEvents;
use Phil\CarpoolBundle\Application\Rides;
use Phil\CarpoolBundle\Application\Seats;
use Phil\CarpoolBundle\Application\WaitingList;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Infrastructure\Console\PurgeCommand;
use Phil\CarpoolBundle\Tests\Functional\App\TestKernel;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use Phil\DevTools\Testing\QueryBudget;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Phil\UserBlocks\UserBlocks;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The bundle in an application: the tables of its mapping, its pages behind the firewall and the voter, its forms posted
 * as a browser without JavaScript posts them, and what the optional packages add.
 */
#[CoversNamespace('Phil\CarpoolBundle')]
final class CarpoolPagesTest extends WebTestCase
{
    use QueryBudget;

    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();

        $kernel = $this->client->getKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
        $this->service(CarpoolEvents::class)->save('spring', 'Spring Days', 'Trois-Rivières', 'America/Toronto', World::at('2027-04-10 09:00'), World::at('2027-04-11 18:00'));
    }

    private function as(string $member): void
    {
        $this->client->loginUser(new InMemoryUser($member, 'x', ['ROLE_USER']));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function ride(string $driver = 'driver'): string
    {
        return $this->service(Rides::class)->offer('spring', $driver, Direction::ToEvent, World::offer())->id;
    }

    public function testFromTheOfferToTheMeetingPoint(): void
    {
        $this->as('driver');
        $this->client->request('GET', '/carpool/spring/rides/new');
        $this->client->submitForm('Offer the ride', [
            'way' => 'both', 'area' => 'Rosemont', 'departs_at' => '2027-04-10T06:30', 'meeting_point' => 'In front of the library',
            'return_departs_at' => '2027-04-11T18:30', 'return_meeting_point' => 'At the gate', 'seats' => '3', 'kilometers' => '140', 'contribution' => '18.90',
        ]);
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'Your ride is offered.');

        $this->as('ada');
        $this->client->request('GET', '/carpool/spring');
        $this->client->clickLink('From Rosemont');
        self::assertSelectorTextNotContains('main', 'library');
        $this->client->submitForm('Ask the driver', ['seats' => '2']);
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect()->getUri();
        self::assertIsString($page);

        $this->as('driver');
        $this->client->request('GET', $page);
        self::assertSelectorTextContains('article h3', 'Name of ada');
        $this->client->submitForm('Accept');

        $this->as('ada');
        $this->client->request('GET', $page);
        self::assertSelectorTextContains('main', 'In front of the library');
    }

    public function testAFormWithoutItsTokenChangesNothing(): void
    {
        $ride = $this->ride();
        $this->as('ada');

        foreach (['/carpool/spring/rides/'.$ride => ['action' => 'ask', 'seats' => '1'], '/carpool/spring/rides/new' => ['way' => 'to_event'], '/carpool/spring/waiting' => ['action' => 'join', 'direction' => 'to_event', 'area' => 'Verdun', 'seats' => '1']] as $path => $fields) {
            $this->client->request('POST', $path, $fields);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('#refusal', 'The form expired.');
        }

        $repository = $this->service(CarpoolRepository::class);
        self::assertSame([[], [], []], [$repository->requestsOf('ada'), $repository->ridesOf('ada'), $repository->waitingOf('ada')]);
    }

    public function testWhoGetsIn(): void
    {
        $this->client->request('GET', '/carpool/spring');
        self::assertResponseStatusCodeSame(401);
        $this->client->request('GET', '/carpool/winter');
        self::assertResponseStatusCodeSame(401, 'an event is not revealed');

        foreach (['outsider' => ['/carpool/spring' => 403, '/carpool/spring/team' => 403], 'ada' => ['/carpool/spring' => 200, '/carpool/spring/team' => 403, '/carpool/winter' => 404, '/carpool/a%20b' => 404, '/carpool/spring/rides/none' => 404], 'organiser' => ['/carpool/spring/team' => 200]] as $member => $pages) {
            $this->as($member);

            foreach ($pages as $page => $status) {
                $this->client->request('GET', $page);
                self::assertResponseStatusCodeSame($status, $member.' '.$page);
            }
        }
    }

    public function testAFieldThatIsAListIsABadRequest(): void
    {
        $ride = $this->ride();
        $this->as('ada');

        foreach ([['GET', '/carpool/spring', ['near' => ['a']]], ['GET', '/carpool/spring', ['page' => ['a']]], ['POST', '/carpool/spring/rides/'.$ride, ['_token' => ['a']]], ['POST', '/carpool/spring/rides/new', ['_token' => ['a']]]] as [$method, $path, $fields]) {
            $this->client->request($method, $path, $fields);
            self::assertResponseStatusCodeSame(400);
        }
    }

    public function testTheBlocksKeepMembersApart(): void
    {
        $ride = $this->ride();
        $store = $this->service(UserBlocksStoreInterface::class);
        new UserBlocks($store, new MockClock(TestKernel::NOW))->block('ada', 'driver');
        $this->as('ada');

        self::assertCount(0, $this->client->request('GET', '/carpool/spring')->filter('article'));
        $this->client->request('GET', '/carpool/spring/rides/'.$ride);
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheLanguageIsThatOfTheReader(): void
    {
        $this->as('ada');
        $this->client->request('GET', '/carpool/spring', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertSelectorTextContains('h1', 'Covoiturage');
        self::assertSelectorExists('html[lang=fr]');
    }

    /**
     * @return iterable<string, array{string, string, int<1, max>}>
     */
    public static function pages(): iterable
    {
        yield 'the rides' => ['ada', '/carpool/spring', 6];
        yield 'what a member has' => ['ada', '/carpool/spring/mine', 6];
        yield 'the team' => ['organiser', '/carpool/spring/team', 6];
    }

    /**
     * @param int<1, max> $budget
     */
    #[DataProvider('pages')]
    public function testThePagesReadAFixedNumberOfQueries(string $member, string $path, int $budget): void
    {
        for ($i = 0; $i < 12; ++$i) {
            $ride = $this->ride('driver-'.$i);
            $this->service(WaitingList::class)->join('spring', Direction::ToEvent, 'member-'.$i, new Area('Verdun'));

            if ($i < 6) {
                $this->service(Seats::class)->ask($ride, 'ada');
            }
        }

        $this->as($member);
        $this->service(EntityManagerInterface::class)->clear();
        $page = $this->assertQueryBudget($budget, fn (): Crawler => $this->client->request('GET', $path));
        self::assertGreaterThan(5, $page->filter('article')->count());
    }

    public function testTheCommandPurges(): void
    {
        $ride = $this->ride();
        $request = $this->service(Seats::class)->ask($ride, 'ada')[0];
        self::assertSame(RequestStatus::Pending, $request->status());
        $clock = self::getContainer()->get('clock');
        self::assertInstanceOf(MockClock::class, $clock);
        $clock->modify('2027-04-26 00:00:00');

        $tester = new CommandTester(new Application($this->client->getKernel())->find(PurgeCommand::NAME));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('1 ended events purged.', $tester->getDisplay());
        self::assertNull($this->service(CarpoolRepository::class)->event('spring'));
    }

    public function testTheScheduleIsConsumed(): void
    {
        $tester = new CommandTester(new Application($this->client->getKernel())->find('debug:scheduler'));
        $tester->execute([]);

        self::assertStringContainsString('phil_carpool', $tester->getDisplay());
        self::assertStringContainsString('PurgeEndedEvents', $tester->getDisplay());
    }
}
