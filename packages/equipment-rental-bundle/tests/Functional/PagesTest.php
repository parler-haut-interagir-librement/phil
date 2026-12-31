<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Functional;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Override;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\LateFee;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\RentalTables;
use Phil\EquipmentRentalBundle\Infrastructure\Http\CalendarController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\CounterController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\EquipmentController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\HandOverController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\KitController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\MyRentalsController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\NewRentalController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\Pages;
use Phil\EquipmentRentalBundle\Infrastructure\Http\RentalController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\TakeBackController;
use Phil\EquipmentRentalBundle\Tests\Functional\App\TestKernel;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Reservation\Interval;
use Phil\Stockroom\Place;
use Phil\Stockroom\Stockroom;
use Phil\StockroomBundle\Infrastructure\Dbal\StockroomTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Pages::class)]
#[CoversClass(CounterController::class)]
#[CoversClass(NewRentalController::class)]
#[CoversClass(RentalController::class)]
#[CoversClass(HandOverController::class)]
#[CoversClass(TakeBackController::class)]
#[CoversClass(EquipmentController::class)]
#[CoversClass(CalendarController::class)]
#[CoversClass(KitController::class)]
#[CoversClass(MyRentalsController::class)]
final class PagesTest extends WebTestCase
{
    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient([], ['HTTP_X_ROLES' => 'ROLE_RENTAL_COUNTER,ROLE_RENTAL_ADMIN']);
        $this->client->disableReboot();

        $connection = $this->service('doctrine.dbal.default_connection', Connection::class);
        $manager = $connection->createSchemaManager();

        foreach ([new RentalTables(), new StockroomTables()] as $tables) {
            foreach (array_reverse($tables->names()) as $name) {
                if ($manager->tableExists($name)) {
                    $manager->dropTable($name);
                }
            }

            foreach ($tables->definitions($connection->getDatabasePlatform()) as $table) {
                $manager->createTable($table);
            }
        }

        $stockroom = $this->service(Stockroom::class, Stockroom::class);
        $shelf = $stockroom->addContainer('Shelf');
        $camera = $stockroom->addItem('CAM', 'Camera', home: $shelf->id);
        $stockroom->receive($camera->id, $shelf->id, 2);
        $this->service(EquipmentCatalog::class, EquipmentCatalog::class)->save(new Equipment('camera', 'Camera', [$camera->id]));
    }

    /**
     * SQLite lets nobody drop a table while another connection is open on a read.
     */
    protected function tearDown(): void
    {
        $this->service('doctrine.dbal.default_connection', Connection::class)->close();
        parent::tearDown();
        gc_collect_cycles();
    }

    #[DataProvider('staffPages')]
    public function testThePagesOfTheStaffAskForTheirRole(string $path, string $role): void
    {
        $this->client->request('GET', '/rental'.$path, server: ['HTTP_X_ROLES' => '']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/rental'.$path, server: ['HTTP_X_ROLES' => $role]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-cache, private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSelectorCount(1, 'h1');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function staffPages(): iterable
    {
        yield 'counter' => ['/counter', 'ROLE_RENTAL_COUNTER'];
        yield 'rentals' => ['/rentals', 'ROLE_RENTAL_COUNTER'];
        yield 'new rental' => ['/rentals/new', 'ROLE_RENTAL_COUNTER'];
        yield 'calendar' => ['/equipment/camera/calendar?month=2027-02', 'ROLE_RENTAL_COUNTER'];
        yield 'equipments' => ['/equipment', 'ROLE_RENTAL_ADMIN'];
        yield 'new equipment' => ['/new-equipment', 'ROLE_RENTAL_ADMIN'];
        yield 'equipment' => ['/equipment/camera', 'ROLE_RENTAL_ADMIN'];
        yield 'kits' => ['/kits', 'ROLE_RENTAL_ADMIN'];
        yield 'new kit' => ['/new-kit', 'ROLE_RENTAL_ADMIN'];
    }

    public function testARentalGoesFromTheFormToItsReturn(): void
    {
        $this->client->request('GET', '/rental/rentals/new');
        $this->client->submitForm('Rent', $this->rental('10:00', '12:00'));
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'The rental is saved.');
        self::assertSelectorTextContains('h1', 'Rental of Ada');

        $this->client->clickLink('Hand over');
        $this->client->submitForm('Hand over the pieces');
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();

        $this->client->clickLink('Take back');
        $this->client->submitForm('Take back the pieces', ['take_back[p0][good]' => '1', 'take_back[p0][damaged]' => '1', 'take_back[p0][note]' => 'broken']);
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'broken');
        self::assertSame(1, $this->service(EquipmentCatalog::class, EquipmentCatalog::class)->equipment('camera')->setAside);
    }

    public function testASpanTakenComesWithTheNextFreeOne(): void
    {
        $this->client->request('GET', '/rental/rentals/new');
        $this->client->submitForm('Rent', $this->rental('10:00', '12:00'));
        $this->client->request('GET', '/rental/rentals/new');

        $page = $this->client->submitForm('Rent', $this->rental('11:00', '13:00'));
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Camera: no piece is free then.', $page->filter('#rental-errors')->text());
        self::assertStringContainsString('Next free time', $page->filter('main')->text());

        $this->client->submitForm('Find the next free time');
        self::assertInputValueSame('rental[start][time]', '12:00');
    }

    public function testAGestureNeedsItsTokenAndTheStateOfTheRental(): void
    {
        $timezone = new DateTimeZone('America/Toronto');
        $span = new Interval(new DateTimeImmutable('2027-01-05 10:00', $timezone), new DateTimeImmutable('2027-01-05 12:00', $timezone));
        $rental = $this->service(RentalDesk::class, RentalDesk::class)->hold(Selection::of('camera'), $span, 'card-1');

        $this->client->request('POST', '/rental/rentals/'.$rental->id.'/cancel', ['cancel' => ['_token' => 'forged']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(RentalStatus::Held, $this->service(Rentals::class, Rentals::class)->get($rental->id)?->status);

        $this->client->request('GET', '/rental/rentals/'.$rental->id.'/cancel');
        self::assertResponseStatusCodeSame(405);

        $this->client->request('GET', '/rental/rentals/'.$rental->id);
        $this->client->submitForm('Confirm');
        self::assertResponseStatusCodeSame(303);
        self::assertSame(RentalStatus::Confirmed, $this->service(Rentals::class, Rentals::class)->get($rental->id)?->status);
    }

    public function testAPersonReadsTheirOwnRentalsOnly(): void
    {
        $timezone = new DateTimeZone('America/Toronto');
        $span = new Interval(new DateTimeImmutable('2027-01-05 10:00', $timezone), new DateTimeImmutable('2027-01-05 12:00', $timezone));
        $this->service(RentalDesk::class, RentalDesk::class)->book(Selection::of('camera'), $span, 'card-1');

        $this->client->request('GET', '/rental/my-rentals', server: ['HTTP_X_RENTER' => 'card-1']);
        self::assertSelectorTextContains('main', '1 × Camera');
        $this->client->request('GET', '/rental/my-rentals', server: ['HTTP_X_RENTER' => 'card-2']);
        self::assertSelectorTextContains('main', 'You have no rental.');
        $this->client->request('GET', '/rental/my-rentals');
        self::assertResponseStatusCodeSame(403);
    }

    public function testPiecesInTheirTurnaroundLeaveOnceTheBoxIsTicked(): void
    {
        [$desk, $counter, $catalog] = [$this->service(RentalDesk::class, RentalDesk::class), $this->service(RentalCounter::class, RentalCounter::class), $this->service(EquipmentCatalog::class, EquipmentCatalog::class)];
        $catalog->change('camera', static fn (Equipment $camera): Equipment => new Equipment($camera->id, $camera->name, $camera->items, turnaroundMinutes: 15));
        $first = $counter->handOver($desk->book(Selection::of('camera'), $this->span('09:00', '09:10'), 'card-1')->id);
        $next = $desk->book(Selection::of('camera', 2), $this->span('09:25', '12:00'), 'card-1');
        $clock = $this->service('clock', MockClock::class);
        $clock->sleep(25 * 60);

        $counter->takeBack($first->id, [new CountedPiece($first->handed[0]->item)]);

        $this->client->request('GET', '/rental/rentals/'.$next->id.'/hand-over');
        self::assertSelectorTextContains('main', 'Camera: until Jan 4, 2027, 9:40');
        $this->client->submitForm('Hand over the pieces');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Camera: one piece is ready, the others are still in their turnaround');

        $this->client->submitForm('Hand over the pieces', ['hand_over[accepted]' => '1']);
        self::assertResponseStatusCodeSame(303);
        self::assertSame(RentalStatus::Out, $this->service(Rentals::class, Rentals::class)->get($next->id)?->status);
    }

    public function testNoBoxIsShownWhenEveryPieceIsReady(): void
    {
        $rental = $this->service(RentalDesk::class, RentalDesk::class)->book(Selection::of('camera'), $this->span('09:00', '12:00'), 'card-1');
        $this->client->request('GET', '/rental/rentals/'.$rental->id.'/hand-over');

        self::assertSelectorNotExists('[name="hand_over[accepted]"]');
    }

    public function testAReturnSentTwiceIsCountedOnce(): void
    {
        $rental = $this->service(RentalDesk::class, RentalDesk::class)->book(Selection::of('camera', 2), $this->span('09:00', '12:00'), 'card-1');
        $this->service(RentalCounter::class, RentalCounter::class)->handOver($rental->id);
        $page = $this->client->request('GET', '/rental/rentals/'.$rental->id.'/take-back');
        $form = $page->selectButton('Take back the pieces')->form(['take_back[p0][good]' => '1']);

        $this->client->submit($form);
        self::assertResponseRedirects('/rental/rentals/'.$rental->id, 303);
        $this->client->submit($form);
        self::assertResponseRedirects('/rental/rentals/'.$rental->id.'/take-back', 303);
        self::assertSame(1, $this->service(Rentals::class, Rentals::class)->get($rental->id)?->outstanding()[0]->quantity);
    }

    public function testADepositPaysTheLateFeeAndTheDamages(): void
    {
        $dollars = Currency::of('CAD');
        $this->service(EquipmentCatalog::class, EquipmentCatalog::class)->change('camera', static fn (Equipment $camera): Equipment => new Equipment($camera->id, $camera->name, $camera->items, deposit: Money::of(5000, $dollars), lateFee: new LateFee(Money::of(500, $dollars))));
        $rental = $this->service(RentalDesk::class, RentalDesk::class)->book(Selection::of('camera', 2), $this->span('09:00', '12:00'), 'card-1');

        $this->client->request('GET', '/rental/rentals/'.$rental->id);
        self::assertSelectorTextContains('main', '100.00');
        $this->client->submitForm('Write down the deposit', ['record[reference]' => 'envelope 12']);
        self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', '/rental/rentals/'.$rental->id.'/hand-over');
        $this->client->submitForm('Hand over the pieces');
        self::assertResponseStatusCodeSame(303);

        // Two pieces, a day and a minute late: two days of 5 $ each.
        $this->service('clock', MockClock::class)->sleep(27 * 3600 + 60);
        $this->client->request('GET', '/rental/counter');
        self::assertSelectorTextContains('main', 'Ada');
        $this->client->request('GET', '/rental/rentals/'.$rental->id.'/take-back');
        $this->client->submitForm('Take back the pieces');
        $this->client->followRedirect();
        $this->client->submitForm('Settle', ['settle[damages][amount]' => '95.50']);
        self::assertResponseStatusCodeSame(303);

        $settlement = $this->service(Rentals::class, Rentals::class)->get($rental->id)?->settlement;
        self::assertSame([2000, 9550, 10000, 1550], [$settlement?->lateFee->minorUnits, $settlement?->damages->minorUnits, $settlement?->charged->minorUnits, $settlement?->due->minorUnits]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', '15.50');
        $this->client->request('POST', '/rental/rentals/'.$rental->id.'/settle', ['settle' => ['damages' => '1']]);
        self::assertResponseStatusCodeSame(303);
        self::assertEquals($settlement, $this->service(Rentals::class, Rentals::class)->get($rental->id)?->settlement);
    }

    public function testTheEquipmentAndTheKitsAreChanged(): void
    {
        $catalog = $this->service(EquipmentCatalog::class, EquipmentCatalog::class);
        $catalog->setAside('camera', 1);

        $this->client->request('GET', '/rental/equipment/camera');
        $this->client->submitForm('Save', ['equipment[name]' => 'Film camera', 'equipment[deposit][amount]' => '20.00']);
        self::assertResponseStatusCodeSame(303);
        $camera = $catalog->equipment('camera');
        self::assertSame(['Film camera', 1, 2000], [$camera->name, $camera->setAside, $camera->deposit?->minorUnits]);

        $this->client->request('GET', '/rental/new-kit');
        $this->client->submitForm('Save', ['kit[id]' => 'duo', 'kit[name]' => 'Duo', 'kit[lines][0][offer]' => 'equipment/camera', 'kit[lines][0][quantity]' => '2']);
        self::assertResponseRedirects('/rental/kits/duo', 303);
        self::assertSame(2, $catalog->kit('duo')->parts->lines[0]->quantity);
    }

    public function testWithoutSecurityThePagesOfTheStaffAreRefusedToAll(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient(['environment' => 'open'], ['HTTP_X_ROLES' => 'ROLE_RENTAL_COUNTER,ROLE_RENTAL_ADMIN']);

        foreach (self::staffPages() as [$path]) {
            $client->request('GET', '/rental'.$path);
            self::assertResponseStatusCodeSame(403, $path);
        }
    }

    public function testThePagesSpeakFrench(): void
    {
        $rental = $this->service(RentalDesk::class, RentalDesk::class)->book(Selection::of('camera'), $this->span('09:00', '12:00'), 'card-1');

        foreach (['/counter', '/rentals', '/rentals/new', '/rentals/'.$rental->id, '/rentals/'.$rental->id.'/hand-over', '/equipment/camera', '/equipment/camera/calendar?month=2027-01', '/new-kit'] as $path) {
            $this->client->request('GET', '/rental'.$path, server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
            self::assertResponseIsSuccessful($path);
            self::assertDoesNotMatchRegularExpression('/\b(Rentals|Equipment|Hand over|Save|Counter|phil_equipment_rental)\b/', $this->client->getCrawler()->filter('body')->text(), $path);
        }
    }

    public function testTheLinksToTheEquipmentAreForItsRole(): void
    {
        $this->client->request('GET', '/rental/counter');
        self::assertSelectorExists('nav a[href="/rental/kits"]');
        $this->client->request('GET', '/rental/counter', server: ['HTTP_X_ROLES' => 'ROLE_RENTAL_COUNTER']);
        self::assertSelectorNotExists('nav a[href="/rental/kits"]');
    }

    public function testAMovementOfTheStockThatFailsKeepsThePiecesHere(): void
    {
        $stockroom = $this->service(Stockroom::class, Stockroom::class);
        $shelf = $stockroom->addContainer('Second shelf');
        $tripod = $stockroom->addItem('TRI', 'Tripod', home: $shelf->id);
        $stockroom->receive($tripod->id, $shelf->id);
        $this->service(EquipmentCatalog::class, EquipmentCatalog::class)->save(new Equipment('tripod', 'Tripod', [$tripod->id]));
        $rental = $this->service(RentalDesk::class, RentalDesk::class)->book(new Selection([new RentalLine('camera'), new RentalLine('tripod')]), $this->span('09:00', '12:00'), 'card-1');
        $stockroom->lose($tripod->id, Place::container($shelf->id));

        $this->client->request('GET', '/rental/rentals/'.$rental->id.'/hand-over');
        $this->client->submitForm('Hand over the pieces');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#hand_over-errors, [role=alert]');
        self::assertSame(RentalStatus::Confirmed, $this->service(Rentals::class, Rentals::class)->get($rental->id)?->status);
        self::assertSame(2, $stockroom->available($stockroom->itemByCode('CAM')->id));
    }

    private function span(string $start, string $end): Interval
    {
        $timezone = new DateTimeZone('America/Toronto');

        return new Interval(new DateTimeImmutable('2027-01-04 '.$start, $timezone), new DateTimeImmutable('2027-01-04 '.$end, $timezone));
    }

    /**
     * @return array<string, string>
     */
    private function rental(string $start, string $end): array
    {
        return [
            'rental[lines][0][offer]' => 'equipment/camera',
            'rental[lines][0][quantity]' => '2',
            'rental[start][date]' => '2027-01-04',
            'rental[start][time]' => $start,
            'rental[end][date]' => '2027-01-04',
            'rental[end][time]' => $end,
            'rental[holder]' => 'card-1',
        ];
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $id, string $class): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
