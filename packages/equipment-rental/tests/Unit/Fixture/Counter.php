<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Exception\RentalRefused;
use Phil\EquipmentRental\LateFee;
use Phil\EquipmentRental\Memory\InMemoryAccessories;
use Phil\EquipmentRental\Memory\InMemoryEquipments;
use Phil\EquipmentRental\Memory\InMemoryKits;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalDecision;
use Phil\EquipmentRental\RentalDeposits;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalRefusal;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\Selection;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Reservation\Interval;
use Phil\Stockroom\Memory\InMemoryBalances;
use Phil\Stockroom\Memory\InMemoryContainers;
use Phil\Stockroom\Memory\InMemoryItems;
use Phil\Stockroom\Memory\InMemoryJournal;
use Phil\Stockroom\Stockroom;
use Phil\Stockroom\Tracking;
use PHPUnit\Framework\Assert;
use Symfony\Component\Clock\MockClock;

/**
 * A whole shop in memory in Montréal, its clock stopped on Monday 2027-03-01 at 10:00, with one shelf.
 */
final readonly class Counter
{
    public const string NOW = '2027-03-01 10:00';

    public MockClock $clock;

    public Stockroom $stockroom;

    public InMemoryEquipments $equipments;

    public InMemoryAccessories $accessories;

    public WatchedRentals $rentals;

    public EventLog $events;

    public DepositDesk $provider;

    public EquipmentCatalog $catalog;

    public RentalAvailability $availability;

    public RentalDesk $desk;

    public RentalCounter $counter;

    public RentalDeposits $deposits;

    public function __construct(?RentalShop $shop = null, string $now = self::NOW, bool $listening = true)
    {
        $shop ??= new RentalShop(self::zone());
        $this->clock = new MockClock($now, self::zone());
        $this->stockroom = new Stockroom(new InMemoryContainers(), new InMemoryItems(), new InMemoryBalances(), new InMemoryJournal(), $this->clock);
        $this->stockroom->addContainer('Shelf', id: 'shelf');

        $this->equipments = new InMemoryEquipments();
        $this->accessories = new InMemoryAccessories();
        $this->rentals = new WatchedRentals();
        $this->events = new EventLog();
        $this->provider = new DepositDesk();
        $events = $listening ? $this->events : null;
        $this->catalog = new EquipmentCatalog($this->equipments, new InMemoryKits(), $this->accessories, $this->rentals, $this->stockroom);
        $this->availability = new RentalAvailability($shop, $this->equipments, $this->rentals, $this->stockroom, $this->clock);
        $this->desk = new RentalDesk($shop, $this->equipments, $this->accessories, $this->rentals, $this->availability, $this->clock, $events);
        $this->counter = new RentalCounter($this->equipments, $this->rentals, $this->availability, $this->stockroom, $this->clock, $events);
        $this->deposits = new RentalDeposits($this->rentals, $this->provider, $this->clock, $events);
    }

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone('America/Toronto');
    }

    public static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, self::zone());
    }

    public static function span(string $start, string $end): Interval
    {
        return new Interval(self::at($start), self::at($end));
    }

    /**
     * Two hours of Monday 2027-03-01 written as `12:00`, or two moments of March as `05 18:00`.
     */
    public static function march(string $start, string $end): Interval
    {
        $moment = static fn (string $written): string => 5 === \strlen($written) ? '2027-03-01 '.$written : '2027-03-'.$written;

        return self::span($moment($start), $moment($end));
    }

    public static function cad(int $cents): Money
    {
        return Money::of($cents, Currency::of('CAD'));
    }

    /**
     * An equipment of interchangeable pieces, all on the shelf; their item has the equipment's identifier.
     */
    public function pieces(string $id, int $pieces, int $preparation = 0, int $turnaround = 0, ?Money $deposit = null, ?LateFee $lateFee = null): void
    {
        $this->stockroom->addItem('CODE-'.$id, 'Piece', home: 'shelf', id: $id);
        $this->stockroom->receive($id, 'shelf', $pieces);

        $this->catalog->save(new Equipment($id, 'Equipment '.$id, [$id], $preparation, $turnaround, deposit: $deposit, lateFee: $lateFee));
    }

    /**
     * An equipment of units followed one by one, all on the shelf.
     *
     * @param non-empty-list<string> $units
     */
    public function units(string $id, array $units, int $turnaround = 0): void
    {
        foreach ($units as $unit) {
            $this->stockroom->addItem('CODE-'.$unit, 'Unit', Tracking::Unit, 'shelf', $unit);
            $this->stockroom->receive($unit, 'shelf');
        }

        $this->catalog->save(new Equipment($id, 'Equipment '.$id, $units, turnaroundMinutes: $turnaround));
    }

    /**
     * A rental booked and handed over at once.
     */
    public function out(string $equipment, int $quantity, Interval $interval): Rental
    {
        return $this->counter->handOver($this->desk->book(Selection::of($equipment, $quantity), $interval, 'account-7')->id);
    }

    public function rental(string $id): Rental
    {
        $rental = $this->rentals->get($id);
        Assert::assertInstanceOf(Rental::class, $rental);

        return $rental;
    }

    /**
     * A rental written as a store reads it, without a check.
     *
     * @param ?list<RentedLine> $lines two chairs by default
     */
    public static function written(Interval $interval, RentalStatus $status = RentalStatus::Confirmed, ?array $lines = null, string $id = 'rental-1', ?DateTimeImmutable $holdExpiresAt = null): Rental
    {
        return new Rental($id, 'account-7', $interval, $lines ?? [new RentedLine('chairs', 2)], $status, self::at(self::NOW), $holdExpiresAt);
    }

    /**
     * The reasons a request is refused for, each as `equipment code {"parameter":value}`, the equipment `-` for the whole
     * rental.
     *
     * @param Closure(): mixed $request
     *
     * @return list<string>
     */
    public static function refusals(Closure $request): array
    {
        try {
            $request();
        } catch (RentalRefused $rentalRefused) {
            return self::reasons($rentalRefused->decision);
        }

        Assert::fail('The rental was not refused.');
    }

    /**
     * @return list<string>
     */
    public static function reasons(RentalDecision $decision): array
    {
        return array_map(
            static fn (RentalRefusal $refusal): string => \sprintf('%s %s %s', $refusal->equipment ?? '-', $refusal->violation->code->value, json_encode((object) $refusal->violation->parameters, \JSON_THROW_ON_ERROR)),
            $decision->refusals,
        );
    }

    /**
     * What the library says of a request it does not take.
     *
     * @param Closure(): mixed $request
     */
    public static function invalid(Closure $request): string
    {
        try {
            $request();
        } catch (InvalidRental $invalidRental) {
            return $invalidRental->getMessage();
        }

        Assert::fail('The request was taken.');
    }
}
