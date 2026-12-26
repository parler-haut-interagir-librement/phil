<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Fixture;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\BookingBundle\Application\Appointments;
use Phil\BookingBundle\Application\AppointmentTypes;
use Phil\BookingBundle\Application\GuestBookings;
use Phil\BookingBundle\Application\Invitations;
use Phil\BookingBundle\Application\PageTypes;
use Phil\BookingBundle\Application\SessionPackages;
use Phil\BookingBundle\Application\SlotWeeks;
use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use Phil\BookingBundle\Domain\ValueObject\CancellationPolicy;
use Phil\BookingBundle\Domain\ValueObject\GuestDetails;
use Phil\BookingBundle\Domain\ValueObject\PageType;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineBookingLinkRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineGuestAppointmentRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineSessionPackageRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineTimeProposalRepository;
use Phil\BookingBundle\Infrastructure\StoredValue\StoredValueSessionLedger;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\DoctrineStoredValueRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Infrastructure\Doctrine\DoctrineReservationRepository;
use Phil\ReservationBundle\Infrastructure\Doctrine\DoctrineResourceRepository;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

/**
 * The services of the bundle on SQLite in memory, or on the connection given, with the real repositories of the
 * reservations and of the store credits, on Monday 1 March 2027 at 7:00 in Toronto. The resource `Anne` is open every
 * day from 9:00 to 17:00.
 */
final readonly class World
{
    public MockClock $clock;

    public EntityManager $entityManager;

    public DoctrineReservationRepository $reservationRows;

    public DoctrineResourceRepository $resources;

    public DoctrineGuestAppointmentRepository $guests;

    public DoctrineBookingLinkRepository $links;

    public DoctrineTimeProposalRepository $proposals;

    public DoctrineSessionPackageRepository $packageRows;

    public DoctrineStoredValueRepository $credits;

    public StoredValueSessionLedger $ledger;

    public RecordingDispatcher $dispatcher;

    public RecordingCharges $charges;

    public RecordingDeposits $deposits;

    public RecordingQuestions $questions;

    public RecordingLogger $logger;

    public Away $away;

    public Reservations $reservations;

    public Appointments $appointments;

    public PageTypes $types;

    public SessionPackages $packages;

    public GuestBookings $bookings;

    public Invitations $invitations;

    public SlotWeeks $weeks;

    public BookableResource $anne;

    public function __construct(?Connection $connection = null, bool $create = true)
    {
        $packages = \dirname(__DIR__, 3);
        $bundles = is_dir($packages.'/reservation-bundle') ? $packages : \dirname(__DIR__, 2).'/vendor/phil';
        $configuration = ORMSetup::createAttributeMetadataConfig([
            \dirname(__DIR__, 2).'/src/Domain/Model',
            $bundles.'/reservation-bundle/src/Domain/Model',
            $bundles.'/commerce-stored-value-bundle/src/Domain/Model',
        ], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager($connection ?? DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);

        if ($create) {
            $this->drop();
            new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
        }

        $this->clock = new MockClock('2027-03-01 12:00:00 UTC');
        $this->reservationRows = new DoctrineReservationRepository($this->entityManager);
        $this->resources = new DoctrineResourceRepository($this->entityManager);
        $this->guests = new DoctrineGuestAppointmentRepository($this->entityManager);
        $this->links = new DoctrineBookingLinkRepository($this->entityManager);
        $this->proposals = new DoctrineTimeProposalRepository($this->entityManager);
        $this->packageRows = new DoctrineSessionPackageRepository($this->entityManager);
        $this->credits = new DoctrineStoredValueRepository($this->entityManager);
        $this->dispatcher = new RecordingDispatcher();
        $this->charges = new RecordingCharges();
        $this->deposits = new RecordingDeposits();
        $this->questions = new RecordingQuestions();
        $this->logger = new RecordingLogger();
        $this->away = new Away();
        $this->anne = $create ? $this->resource() : $this->resources->all()[0] ?? throw new RuntimeException('The first process creates the resource.');

        $this->types = new PageTypes(
            new PageType(new AppointmentType('consultation', $this->anne->id, [30, 60], new CancellationPolicy(1440, self::dollars('25.00'), self::dollars('40.00'))), 'Consultation'),
            new PageType(new AppointmentType('coaching', $this->anne->id, [60], new CancellationPolicy(1440)), deposit: self::dollars('20.00')),
            new PageType(new AppointmentType('private', $this->anne->id, [30]), private: true),
            new PageType(new AppointmentType('intake', $this->anne->id, [30]), form: 'intake'),
            new PageType(new AppointmentType('firm', $this->anne->id, [30], new CancellationPolicy(reschedulable: false)), cancellable: false),
            new PageType(new AppointmentType('short', $this->anne->id, [30], step: 5)),
        );
        $this->reservations = new Reservations($this->resources, $this->reservationRows, $this->clock, $this->dispatcher);
        $this->appointments = new Appointments($this->reservations, $this->reservationRows, $this->resources, new AppointmentTypes(...array_map(static fn (PageType $page): AppointmentType => $page->type, $this->types->all())), $this->clock, $this->charges, $this->away);
        $this->ledger = new StoredValueSessionLedger($this->entityManager, $this->credits, $this->clock);
        $this->packages = new SessionPackages($this->packageRows, $this->ledger, $this->clock);
        $this->bookings = $this->bookings();
        $this->invitations = new Invitations($this->types, $this->appointments, $this->links, $this->proposals, $this->clock);
        $this->weeks = new SlotWeeks($this->appointments, $this->resources, $this->clock);
    }

    /**
     * The bookings as an application without the optional services has them.
     */
    public function bareBookings(): GuestBookings
    {
        return new GuestBookings($this->types, $this->appointments, $this->reservations, $this->reservationRows, $this->guests, $this->links, $this->proposals, $this->clock);
    }

    public function drop(): void
    {
        new SchemaTool($this->entityManager)->dropSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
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

    public static function guest(string $name = 'Ada Lovelace', string $email = 'ada@example.org', ?string $note = null, string $locale = 'en'): GuestDetails
    {
        return new GuestDetails($name, $email, $note, $locale);
    }

    /**
     * The reservation as its row is now.
     */
    public function reservation(string $id): Reservation
    {
        return $this->reservationRows->get($id) ?? throw new RuntimeException('No such reservation.');
    }

    /**
     * How many rows a table has.
     */
    public function count(string $table): int
    {
        $count = $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table);

        return is_numeric($count) ? (int) $count : throw new RuntimeException('A count is a number.');
    }

    private function bookings(): GuestBookings
    {
        return new GuestBookings($this->types, $this->appointments, $this->reservations, $this->reservationRows, $this->guests, $this->links, $this->proposals, $this->clock, $this->dispatcher, $this->deposits, $this->questions, $this->packages, $this->logger);
    }

    private function resource(): BookableResource
    {
        $anne = BookableResource::create('Anne', 1, 'America/Toronto');
        $anne->openOn(array_fill(1, 7, [[540, 1_020]]));

        $this->resources->save($anne);

        return $anne;
    }
}
