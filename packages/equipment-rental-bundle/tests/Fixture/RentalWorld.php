<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Fixture;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\LateFee;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalDeposits;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalAccessories;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalEquipments;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalKits;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentalDirectory;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentals;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRenterRecords;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\RentalTables;
use Phil\EquipmentRentalBundle\Infrastructure\Deposit\ManualDeposits;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Reservation\Interval;
use Phil\Stockroom\Stockroom;
use Phil\StockroomBundle\Infrastructure\Dbal\DbalBalances;
use Phil\StockroomBundle\Infrastructure\Dbal\DbalContainers;
use Phil\StockroomBundle\Infrastructure\Dbal\DbalItems;
use Phil\StockroomBundle\Infrastructure\Dbal\DbalJournal;
use Phil\StockroomBundle\Infrastructure\Dbal\StockroomTables;
use Phil\StockroomBundle\Infrastructure\Dbal\StockroomTransactions;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\MockClock;

/**
 * The library on the tables of a connection, with four cameras in the stockroom: they ask for a deposit of 20 $ and a
 * late fee of 5 $ a day each, and an hour of turnaround. The clock starts on 4 January 2027 at 9:00 in Montréal.
 */
final readonly class RentalWorld
{
    public MockClock $clock;

    public RentalTables $tables;

    public Stockroom $stockroom;

    public DbalEquipments $equipments;

    public DbalKits $kits;

    public DbalAccessories $accessories;

    public DbalRentals $rentals;

    public DbalRentalDirectory $directory;

    public EquipmentCatalog $catalog;

    public RentalAvailability $availability;

    public RentalDesk $desk;

    public RentalCounter $counter;

    public RentalDeposits $deposits;

    public HolderErasure $erasure;

    public string $cameras;

    /**
     * @param bool $new    false on the tables another world filled
     * @param bool $create false to empty the tables rather than create them again: much faster on a server
     */
    public function __construct(
        public Connection $connection,
        public RecordingDispatcher $events = new RecordingDispatcher(),
        bool $new = true,
        bool $create = true,
    ) {
        $timezone = new DateTimeZone('America/Toronto');
        $stock = new StockroomTables('phil_rental_test_stock_');
        $this->clock = new MockClock('2027-01-04 09:00:00', $timezone);
        $this->tables = new RentalTables('phil_rental_test_');
        $manager = $connection->createSchemaManager();

        foreach ($new ? [$this->tables, $stock] : [] as $tables) {
            if (!$create) {
                foreach ($tables->names() as $name) {
                    $connection->executeStatement('DELETE FROM '.$name);
                }

                continue;
            }

            foreach (array_reverse($tables->names()) as $name) {
                if ($manager->tableExists($name)) {
                    $manager->dropTable($name);
                }
            }

            foreach ($tables->definitions($connection->getDatabasePlatform()) as $table) {
                $manager->createTable($table);
            }
        }

        $this->stockroom = new Stockroom(new DbalContainers($connection, $stock), new DbalItems($connection, $stock), new DbalBalances($connection, $stock), new DbalJournal($connection, $stock), $this->clock);
        $this->equipments = new DbalEquipments($connection, $this->tables);
        $this->kits = new DbalKits($connection, $this->tables);
        $this->accessories = new DbalAccessories($connection, $this->tables);
        $this->rentals = new DbalRentals($connection, $this->tables, new StockroomTransactions($connection, $stock), $timezone);
        $this->directory = new DbalRentalDirectory($connection, $this->tables, $this->equipments, $this->kits, $timezone);
        $shop = new RentalShop($timezone);
        $this->catalog = new EquipmentCatalog($this->equipments, $this->kits, $this->accessories, $this->rentals, $this->stockroom);
        $this->availability = new RentalAvailability($shop, $this->equipments, $this->rentals, $this->stockroom, $this->clock);
        $this->desk = new RentalDesk($shop, $this->equipments, $this->accessories, $this->rentals, $this->availability, $this->clock, $events);
        $this->counter = new RentalCounter($this->equipments, $this->rentals, $this->availability, $this->stockroom, $this->clock, $events);
        $this->deposits = new RentalDeposits($this->rentals, new ManualDeposits(), $this->clock, $events);
        $this->erasure = new HolderErasure(new DbalRenterRecords($connection, $this->tables, $this->rentals), $events);

        if (!$new) {
            $this->cameras = $this->stockroom->itemByCode('CAM')->id;

            return;
        }

        $shelf = $this->stockroom->addContainer('Shelf', id: 'shelf');
        $this->cameras = $this->stockroom->addItem('CAM', 'Camera', home: $shelf->id)->id;
        $this->stockroom->receive($this->cameras, $shelf->id, 4);
        $dollars = Currency::of('CAD');
        $this->catalog->save(new Equipment('camera', 'Camera', [$this->cameras], turnaroundMinutes: 60, deposit: Money::of(2000, $dollars), lateFee: new LateFee(Money::of(500, $dollars))));
    }

    /**
     * The tables another process made, on a connection of its own.
     */
    public static function again(string $url): self
    {
        return new self(self::connect($url), new: false);
    }

    public static function connect(string $url): Connection
    {
        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'mariadb' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    /**
     * An equipment of the name given, its item of the same identifier.
     */
    public function add(string $equipment, int $pieces, int $turnaround = 0): void
    {
        $this->stockroom->addItem('CODE-'.$equipment, $equipment, home: 'shelf', id: $equipment);
        $this->stockroom->receive($equipment, 'shelf', $pieces);

        $this->catalog->save(new Equipment($equipment, $equipment, [$equipment], turnaroundMinutes: $turnaround));
    }

    /**
     * @param ?LoggerInterface $queries what is told each statement
     */
    public static function sqlite(?LoggerInterface $queries = null): self
    {
        $configuration = new Configuration();

        if ($queries instanceof LoggerInterface) {
            $configuration->setMiddlewares([new Middleware($queries)]);
        }

        return new self(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration));
    }

    public function span(string $start, string $end): Interval
    {
        $timezone = new DateTimeZone('America/Toronto');

        return new Interval(new DateTimeImmutable($start, $timezone), new DateTimeImmutable($end, $timezone));
    }
}
