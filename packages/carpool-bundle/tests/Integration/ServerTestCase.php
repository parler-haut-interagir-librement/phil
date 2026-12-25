<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use Phil\Geo\Coordinates;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The carpool on a real server read from the environment: what comes back is what was kept, identifiers that differ by
 * case or accent stay apart, and answers given at the same instant by several processes never give a seat twice nor
 * place a passenger twice.
 */
abstract class ServerTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        if ($this->connection instanceof Connection) {
            foreach (['waiting', 'request', 'ride', 'event'] as $table) {
                $this->connection->executeStatement('DROP TABLE IF EXISTS phil_carpool_'.$table);
            }

            $this->connection->close();
        }

        $this->connection = null;
    }

    public function testARideComesBackWhole(): void
    {
        $world = $this->world();
        $ride = $world->ride(offer: World::offer(area: 'Montréal 🚗', meetingPoint: "Line one\nLine two é", coordinates: Coordinates::of(45.5, -73.57)));
        $world->entityManager->clear();
        $read = $world->repository->ride($ride->id);

        self::assertInstanceOf(Ride::class, $read);
        self::assertNotSame($ride, $read);
        self::assertSame(['Montréal 🚗', "Line one\nLine two é", '10.00', '2027-04-10 06:30:00 America/Toronto', '2027-03-20 12:00:00'], [$read->area()->label(), $read->meetingPoint(), $read->contribution()->toDecimal(), $read->departsAt(World::at('now')->getTimezone())->format('Y-m-d H:i:s e'), $read->offeredAt()->format('Y-m-d H:i:s')]);
        self::assertEquals(Coordinates::of(45.5, -73.57), $read->area()->coordinates());
    }

    public function testMembersWhoDifferByCaseOrAccentAreKeptApart(): void
    {
        $world = $this->world();

        foreach (['ada', 'Ada', 'àda'] as $member) {
            $world->ride($member);
            $world->waiting->join(World::EVENT, Direction::ToEvent, $member, new Area('Verdun'));
        }

        self::assertCount(1, $world->repository->ridesOf('Ada'));
        self::assertSame(['Ada'], [$world->repository->ridesOf('Ada')[0]->driver]);
        self::assertCount(1, $world->repository->waitingOf('ada'));
        self::assertNull($world->repository->event('SPRING'));
        self::assertNull($world->repository->ride("\0"));
        self::assertNull($world->repository->ride('none'));
    }

    public function testTheRoundOfAnEvent(): void
    {
        $world = $this->world();
        [$there] = $world->bothWays();
        $waiting = $world->waiting->join(World::EVENT, Direction::ToEvent, 'bob', new Area('Verdun'));
        $world->waiting->propose(World::EVENT, $waiting->id, $there->id);
        $world->ask($there, 'bob');

        $asked = $world->seats->ask($there->id, 'ada', 1, bothWays: true);
        $world->seats->accept($asked[0]->id, 'driver');
        $mine = $world->board->mine($world->events->get(World::EVENT), 'ada');

        self::assertSame([RequestStatus::Accepted, RequestStatus::Pending], [$mine->seats[0]->ride->status, $mine->seats[1]->ride->status]);
        self::assertSame(1, $world->repository->countWaiting(World::EVENT, Direction::ToEvent));
        self::assertCount(1, $world->board->team($world->events->get(World::EVENT), 'organiser')->waiting);

        $world->travel('2027-04-25 18:00');
        self::assertSame([World::EVENT], $world->events->purgeEnded());
        self::assertSame([0, 0, 0, 0], $world->rows());
    }

    public function testTheLastSeatIsGivenOnce(): void
    {
        $world = $this->world();
        $ride = $world->ride(offer: World::offer(seats: 1));
        $answers = array_map(static fn (int $number): array => [$world->ask($ride, 'member-'.$number)->id, 'driver'], range(1, 6));

        self::assertSame(['accepted', ...array_fill(0, 5, 'not_enough_seats')], $this->race('accept', $answers));
        self::assertSame(1, $this->accepted($world, $ride));
    }

    public function testAPassengerIsPlacedOnceWhenSeveralDriversAccept(): void
    {
        $world = $this->world();
        $answers = [];

        foreach (range(1, 6) as $number) {
            $answers[] = [$world->ask($world->ride('driver-'.$number), 'ada')->id, 'driver-'.$number];
        }

        // The requests left are deleted with the first acceptance: the others find nothing.
        self::assertSame(['accepted', ...array_fill(0, 5, 'missing')], $this->race('accept', $answers));
        $world->entityManager->clear();
        self::assertSame([RequestStatus::Accepted], array_map(static fn (SeatRequest $one): RequestStatus => $one->status(), $world->repository->requestsOf('ada')));
    }

    public function testAMemberSendingTheFormTwiceAsksOnce(): void
    {
        $world = $this->world();
        $ride = $world->ride();

        self::assertSame(['already_asked', 'already_asked', 'already_asked', 'asked'], $this->race('ask', array_fill(0, 4, [$ride->id, 'ada'])));
        self::assertSame([1, 1, 1, 0], $world->rows());
    }

    protected function connection(): Connection
    {
        return $this->connection ??= $this->connect();
    }

    private function world(): World
    {
        $world = new World($this->connection());
        $world->event();

        return $world;
    }

    private function connect(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    private function accepted(World $world, Ride $ride): int
    {
        $world->entityManager->clear();

        return \count(array_filter($world->repository->requestsFor([$ride->id])[$ride->id], static fn (SeatRequest $one): bool => $one->is(RequestStatus::Accepted)));
    }

    /**
     * One process for each, set off together.
     *
     * @param list<array{string, string}> $racers what each acts on, and who it is
     *
     * @return list<string> what each got, sorted
     */
    private function race(string $action, array $racers): array
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $barrier = sys_get_temp_dir().'/phil-carpool-race-'.bin2hex(random_bytes(8));
        $processes = [];

        foreach ($racers as [$target, $member]) {
            $process = new Process([$php, __DIR__.'/race.php', (string) getenv($this->variable()), $action, $target, $member, $barrier]);
            $process->start();
            $processes[] = $process;
        }

        // Every racer has had the time to connect; the file sets them off together.
        usleep(800_000);
        touch($barrier);
        $outcomes = [];

        foreach ($processes as $process) {
            $process->wait();
            self::assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $outcomes[] = trim($process->getOutput());
        }

        unlink($barrier);
        sort($outcomes);

        return $outcomes;
    }
}
