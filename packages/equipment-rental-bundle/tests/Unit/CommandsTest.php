<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit;

use Closure;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\PickedPiece;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRentalBundle\Application\RentalRetention;
use Phil\EquipmentRentalBundle\Event\PhotosForgotten;
use Phil\EquipmentRentalBundle\Infrastructure\Console\ExpireHoldsCommand;
use Phil\EquipmentRentalBundle\Infrastructure\Console\ForgetCommand;
use Phil\EquipmentRentalBundle\Infrastructure\Console\SchemaCommand;
use Phil\EquipmentRentalBundle\Tests\Fixture\RentalWorld;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ExpireHoldsCommand::class)]
#[CoversClass(ForgetCommand::class)]
#[CoversClass(SchemaCommand::class)]
#[CoversClass(RentalRetention::class)]
final class CommandsTest extends TestCase
{
    public function testTheSchemaIsShownThenCreatedThenThere(): void
    {
        $world = RentalWorld::sqlite();
        $manager = $world->connection->createSchemaManager();
        $manager->dropTable($world->tables->kits);

        $command = new SchemaCommand($world->connection, $world->tables);

        $shown = $this->display($command(...));
        self::assertStringContainsString('CREATE TABLE '.$world->tables->kits, $shown);
        self::assertStringContainsString('); ', $shown, 'a statement to paste');
        self::assertStringContainsString('1 tables missing: run again with --force to create them.', $shown);
        self::assertFalse($manager->tableExists($world->tables->kits), 'shown only');
        self::assertStringContainsString('Created: '.$world->tables->kits.'.', $this->display($command(...), ['--force' => true]));
        self::assertTrue($manager->tableExists($world->tables->kits));
        $done = $this->display($command(...));
        self::assertStringContainsString('The tables of the rentals are there.', $done);
        self::assertStringNotContainsString('missing', $done);
    }

    public function testTheHoldsPastTheirTimeExpire(): void
    {
        $world = RentalWorld::sqlite();
        $held = $world->desk->hold(Selection::of('camera'), $world->span('2027-01-05 09:00', '2027-01-05 17:00'), 'card-1');
        $command = new ExpireHoldsCommand($world->desk);

        self::assertStringContainsString('Holds expired: 0.', $this->display($command(...)));
        $world->clock->sleep(31 * 60);
        self::assertStringContainsString('Holds expired: 1.', $this->display($command(...)));
        self::assertSame(RentalStatus::Expired, $world->rentals->get($held->id)?->status);
        self::assertStringContainsString('Holds expired: 0.', $this->display($command(...)));
    }

    public function testTheRentalsKeptLongEnoughAreRemoved(): void
    {
        $world = RentalWorld::sqlite();
        $rental = $world->desk->book(Selection::of('camera'), $world->span('2027-01-05 09:00', '2027-01-05 17:00'), 'card-1');
        $world->desk->cancel($rental->id);
        $command = new ForgetCommand($world->erasure, new RentalRetention($world->desk, $world->clock));

        $world->clock->sleep(364 * 86_400 + 1);
        self::assertStringContainsString('Rentals removed: 0.', $this->display($command(...)));
        $world->clock->sleep(2 * 86_400);
        self::assertStringContainsString('Rentals removed: 1.', $this->display($command(...)));
        self::assertNull($world->rentals->get($rental->id));
    }

    public function testThePhotosOfTheRentalsRemovedAreTold(): void
    {
        $world = RentalWorld::sqlite();

        foreach (['card-1', 'card-2'] as $holder) {
            $rental = $world->desk->book(Selection::of('camera'), $world->span('2027-01-04 09:00', '2027-01-05 17:00'), $holder)->id;
            $world->deposits->record($rental, 'envelope');
            $world->counter->handOver($rental, [new PickedPiece($world->cameras, 1, new Evidence(null, [$holder.'-out']))]);
            $world->counter->takeBack($rental, [new CountedPiece($world->cameras, 1, PieceCondition::Good, new Evidence(null, [$holder.'-back', $holder.'-bag']))]);
            $world->deposits->settle($rental);
        }

        $world->clock->sleep(40 * 86_400);
        self::assertSame(2, new RentalRetention($world->desk, $world->clock, 30, $world->events)->forget());
        $photos = array_merge(...array_map(static fn (PhotosForgotten $event): array => $event->photos, $world->events->of(PhotosForgotten::class)));
        sort($photos);
        self::assertSame(['card-1-back', 'card-1-bag', 'card-1-out', 'card-2-back', 'card-2-bag', 'card-2-out'], $photos);
        self::assertSame(0, new RentalRetention($world->desk, $world->clock, 30, $world->events)->forget());
        self::assertCount(1, $world->events->of(PhotosForgotten::class));

        $rental = $world->desk->book(Selection::of('camera'), new Interval($world->clock->now(), $world->clock->now()->modify('+1 day')), 'card-3')->id;
        $world->deposits->record($rental, 'envelope');
        $world->counter->handOver($rental, [new PickedPiece($world->cameras, 1, new Evidence(null, ['photo']))]);
        $world->counter->takeBack($rental, [new CountedPiece($world->cameras)]);
        $world->deposits->settle($rental);
        $world->clock->sleep(40 * 86_400);
        self::assertSame(1, new RentalRetention($world->desk, $world->clock, 30)->forget(), 'with nobody to tell');
    }

    public function testMoreRentalsThanOneQueryReadsAreRemoved(): void
    {
        $world = RentalWorld::sqlite();
        $rental = $world->desk->cancel($world->desk->book(Selection::of('camera'), $world->span('2027-01-05 09:00', '2027-01-05 17:00'), 'card-1')->id);
        $world->connection->transactional(static function () use ($world, $rental): void {
            for ($number = 1; $number <= 500; ++$number) {
                $world->rentals->save(new Rental('rental-'.$number, 'card-1', $rental->interval, $rental->lines, $rental->status, $rental->createdAt, closedAt: $rental->closedAt));
            }
        });

        $world->clock->sleep(366 * 86_400);
        self::assertSame(501, new RentalRetention($world->desk, $world->clock)->forget());
    }

    /**
     * @param array<string, bool> $input
     */
    private function display(Closure $command, array $input = []): string
    {
        $tester = new CommandTester(new Command('test', $command));
        $tester->execute($input);
        $tester->assertCommandIsSuccessful();

        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
