<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\CarpoolBundle\Application\CarpoolBoard;
use Phil\CarpoolBundle\Application\CarpoolEvents;
use Phil\CarpoolBundle\Application\CostSharing;
use Phil\CarpoolBundle\Application\Rides;
use Phil\CarpoolBundle\Application\Seats;
use Phil\CarpoolBundle\Application\WaitingList;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\CarpoolBundle\Infrastructure\Doctrine\DoctrineCarpoolRepository;
use Phil\Geo\Coordinates;
use Phil\Money\Currency;
use Phil\Money\Money;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

/**
 * The services of the bundle on SQLite in memory, or on the connection given, on 20 March 2027, three weeks before the
 * event `spring`: 10 April at 9:00 to 11 April at 18:00 in Toronto.
 */
final readonly class World
{
    public const string EVENT = 'spring';

    public MockClock $clock;

    public EntityManager $entityManager;

    public DoctrineCarpoolRepository $repository;

    public RecordingDispatcher $dispatcher;

    public KeptApart $meetings;

    public Names $names;

    public CostSharing $costs;

    public CarpoolEvents $events;

    public Rides $rides;

    public Seats $seats;

    public WaitingList $waiting;

    public CarpoolBoard $board;

    public function __construct(?Connection $connection = null, bool $create = true)
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager($connection ?? DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);

        if ($create) {
            $tool = new SchemaTool($this->entityManager);
            $tables = $this->entityManager->getMetadataFactory()->getAllMetadata();
            $tool->dropSchema($tables);
            $tool->createSchema($tables);
        }

        $this->clock = new MockClock('2027-03-20 12:00:00 UTC');
        $this->repository = new DoctrineCarpoolRepository($this->entityManager);
        $this->dispatcher = new RecordingDispatcher();
        $this->meetings = new KeptApart();
        $this->names = new Names();
        $this->costs = new CostSharing('CAD', '0.54');
        $this->events = new CarpoolEvents($this->repository, $this->clock);
        $this->rides = new Rides($this->repository, $this->costs, $this->clock, $this->dispatcher);
        $this->seats = new Seats($this->repository, $this->clock, $this->dispatcher, $this->meetings);
        $this->waiting = new WaitingList($this->repository, $this->clock, $this->dispatcher, $this->meetings);
        $this->board = new CarpoolBoard($this->repository, $this->clock, $this->names, $this->meetings, new Links());
    }

    /**
     * Moves the clock to a time of Toronto.
     */
    public function travel(string $moment): void
    {
        $this->clock->modify('@'.self::at($moment)->getTimestamp());
    }

    public static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('America/Toronto'));
    }

    public static function dollars(string $amount): Money
    {
        return Money::ofDecimal($amount, Currency::of('CAD'));
    }

    public static function offer(string $departsAt = '2027-04-10 06:30', int $seats = 3, string $contribution = '10.00', int $kilometers = 140, string $area = 'Rosemont', string $meetingPoint = 'In front of the library', ?Coordinates $coordinates = null): RideOffer
    {
        return new RideOffer(self::at($departsAt), new Area($area, $coordinates), $meetingPoint, $seats, $kilometers, self::dollars($contribution));
    }

    public function event(string $id = self::EVENT): CarpoolEvent
    {
        return $this->events->save($id, 'Spring Days', 'Trois-Rivières', 'America/Toronto', self::at('2027-04-10 09:00'), self::at('2027-04-11 18:00'));
    }

    public function ride(string $driver = 'driver', ?RideOffer $offer = null, Direction $direction = Direction::ToEvent, string $event = self::EVENT): Ride
    {
        return $this->rides->offer($event, $driver, $direction, $offer ?? self::offer(Direction::ToEvent === $direction ? '2027-04-10 06:30' : '2027-04-11 18:30'));
    }

    /**
     * @return array{Ride, Ride}
     */
    public function bothWays(string $driver = 'driver', int $seats = 3): array
    {
        return $this->rides->offerBothWays(self::EVENT, $driver, self::offer(seats: $seats), self::offer('2027-04-11 18:30', seats: $seats));
    }

    public function ask(Ride $ride, string $passenger = 'passenger', int $seats = 1): SeatRequest
    {
        return $this->seats->ask($ride->id, $passenger, $seats)[0];
    }

    public function accepted(Ride $ride, string $passenger = 'passenger', int $seats = 1): SeatRequest
    {
        $request = $this->ask($ride, $passenger, $seats);
        $this->seats->accept($request->id, $ride->driver);

        return $request;
    }

    /**
     * What the tables hold of a request, read again.
     */
    public function stored(SeatRequest $request): SeatRequest
    {
        $this->entityManager->clear();

        return $this->repository->request($request->id) ?? throw new RuntimeException('The request is gone.');
    }

    /**
     * How many rows each table holds: events, rides, requests, people waiting.
     *
     * @return list<int>
     */
    public function rows(): array
    {
        return array_map(function (string $table): int {
            $count = $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM phil_carpool_'.$table);

            return is_numeric($count) ? (int) $count : throw new RuntimeException('A count is a number.');
        }, ['event', 'ride', 'request', 'waiting']);
    }
}
