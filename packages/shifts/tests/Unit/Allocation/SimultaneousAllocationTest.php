<?php

declare(strict_types=1);

namespace Phil\Shifts\Tests\Unit\Allocation;

use Closure;
use Phil\Shifts\Allocation\FairAllocator;
use Phil\Shifts\Allocation\SimultaneousAllocation;
use Phil\Shifts\Event\VolunteerConfirmed;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Exception\ShiftRefused;
use Phil\Shifts\Roster\Conflicts;
use Phil\Shifts\Roster\Place;
use Phil\Shifts\Roster\Roster;
use Phil\Shifts\Shift\AssignmentMode;
use Phil\Shifts\Tests\Fixtures\Shifts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SimultaneousAllocation::class)]
final class SimultaneousAllocationTest extends TestCase
{
    /**
     * @param list<string> $interested in the order they express their interest, a minute apart
     */
    private function roster(string $id, array $interested, int $capacity = 1, string $from = '09:00:00', string $to = '12:00:00', int $minute = 0): Roster
    {
        $roster = Roster::open(Shifts::desk($capacity, 0, AssignmentMode::Interest, id: $id, from: $from, to: $to));

        foreach ($interested as $volunteer) {
            $roster = $roster->expressInterest($volunteer, [], Shifts::at(\sprintf('07:%02d:00', $minute++)));
        }

        return $roster;
    }

    /**
     * @param list<Place> $places
     *
     * @return list<string>
     */
    private function volunteers(array $places): array
    {
        return array_map(static fn (Place $place): string => $place->volunteer, $places);
    }

    public function testAVolunteerInterestedInBothGetsTheOneNobodyElseCanTake(): void
    {
        $desk = $this->roster('desk', ['ada', 'bob']);
        $bar = $this->roster('bar', ['ada'], minute: 30);

        self::assertSame(['ada'], $this->volunteers($desk->allocate(new FairAllocator(), [], Shifts::at('08:00:00'))->confirmed()), 'alone, the desk goes to the first interested');

        [$desk, $bar] = new SimultaneousAllocation()->allocate([$desk, $bar], Shifts::at('08:00:00'));

        self::assertSame(['bob'], $this->volunteers($desk->confirmed()));
        self::assertSame(['ada'], $this->volunteers($bar->confirmed()));
        self::assertEquals([new VolunteerConfirmed('desk', 'bob')], $desk->changes);
        self::assertEquals([new VolunteerConfirmed('bar', 'ada')], $bar->changes);
        self::assertSame(['ada'], $this->volunteers($desk->interested()), 'still interested, which Conflicts tells apart');
    }

    public function testEachGetsTheShiftTheyAskedForFirst(): void
    {
        $desk = $this->roster('desk', ['ada'], 2)->expressInterest('cy', [], Shifts::at('07:45:00'));
        $bar = $this->roster('bar', ['cy', 'ada'], 2, minute: 30);

        [$desk, $bar] = new SimultaneousAllocation()->allocate([$desk, $bar], Shifts::at('08:00:00'));

        self::assertSame(['ada'], $this->volunteers($desk->confirmed()));
        self::assertSame(['cy'], $this->volunteers($bar->confirmed()));
    }

    public function testTheEarliestInterestRanksFirstWhateverTheOrderOfTheRosters(): void
    {
        $desk = $this->roster('desk', ['ada'], 1, minute: 40);
        $bar = $this->roster('bar', ['ada'], 1, minute: 10);

        [$desk, $bar] = new SimultaneousAllocation()->allocate([$desk, $bar], Shifts::at('08:00:00'));

        self::assertSame([[], ['ada']], [$this->volunteers($desk->confirmed()), $this->volunteers($bar->confirmed())]);
    }

    public function testAVolunteerConfirmedInOneShiftIsNotGivenAnother(): void
    {
        $desk = $this->roster('desk', [], 2)->assign('dee', 'grace', Shifts::at('07:00:00'));
        $bar = $this->roster('bar', ['dee', 'eve@example.com'], 2);

        [$desk, $bar] = new SimultaneousAllocation()->allocate([$desk, $bar], Shifts::at('08:00:00'));

        self::assertSame(['dee'], $this->volunteers($desk->confirmed()));
        self::assertSame(['eve@example.com'], $this->volunteers($bar->confirmed()), 'any volunteer identifier, an e-mail address too');
        self::assertSame(['dee'], $this->volunteers($bar->interested()));
    }

    public function testMoreInterestedThanPlacesAreDrawnTheSameWayEveryTime(): void
    {
        $desk = $this->roster('desk', ['ada', 'bob', 'cy', '42']);
        $bar = $this->roster('bar', ['bob', 'cy', '42'], minute: 30);
        $allocation = new SimultaneousAllocation();

        $first = $allocation->allocate([$desk, $bar], Shifts::at('08:00:00'));
        $again = $allocation->allocate([$desk, $bar], Shifts::at('08:00:00'));

        self::assertEquals($first, $again);
        self::assertCount(1, $first[0]->confirmed());
        self::assertCount(1, $first[1]->confirmed());
        self::assertNotSame($this->volunteers($first[0]->confirmed()), $this->volunteers($first[1]->confirmed()));
        self::assertCount(3, $first[0]->interested());
    }

    public function testNobodyInterestedChangesNothing(): void
    {
        $desk = $this->roster('desk', []);
        $bar = $this->roster('bar', [])->assign('ada', 'grace', Shifts::at('07:00:00'));

        $allocated = new SimultaneousAllocation()->allocate([$desk, $bar], Shifts::at('08:00:00'));

        self::assertSame([[], []], [$allocated[0]->changes, $allocated[1]->changes]);
        self::assertSame(['ada'], $this->volunteers($allocated[1]->confirmed()));
        self::assertCount(1, new SimultaneousAllocation()->allocate([$this->roster('desk', ['ada'])], Shifts::at('08:00:00'))[0]->confirmed());
    }

    public function testTheRestAskedBetweenShiftsMakesThemSimultaneous(): void
    {
        $morning = $this->roster('morning', ['ada']);
        $noon = $this->roster('noon', ['ada'], from: '12:00:00', to: '15:00:00', minute: 30);

        [$morning, $noon] = new SimultaneousAllocation(new Conflicts(30))->allocate([$morning, $noon], Shifts::at('08:00:00'));
        self::assertSame([['ada'], []], [$this->volunteers($morning->confirmed()), $this->volunteers($noon->confirmed())]);

        $this->assertInvalid('Shifts allocated together are distinct and overlap one another.', static fn (): array => new SimultaneousAllocation()->allocate([$morning, $noon], Shifts::at('08:00:00')));
    }

    public function testTheShiftsAreDistinctAndAtMostTwenty(): void
    {
        $desk = $this->roster('desk', ['ada']);
        $this->assertInvalid('Shifts allocated together are distinct and overlap one another.', static fn (): array => new SimultaneousAllocation()->allocate([$desk, $desk], Shifts::at('08:00:00')));

        $twenty = array_map(fn (int $index): Roster => $this->roster('s'.$index, ['ada']), range(1, 20));
        self::assertCount(20, new SimultaneousAllocation()->allocate($twenty, Shifts::at('08:00:00')));
        $this->assertInvalid('At most 20 shifts are allocated together.', fn (): array => new SimultaneousAllocation()->allocate([...$twenty, $this->roster('s21', [])], Shifts::at('08:00:00')));
    }

    public function testOnlyOpenShiftsAllocatedByInterest(): void
    {
        $desk = $this->roster('desk', ['ada']);
        $signUp = Roster::open(Shifts::desk(1, 0, AssignmentMode::SelfSignUp, id: 'bar'));

        try {
            new SimultaneousAllocation()->allocate([$desk, $signUp], Shifts::at('08:00:00'));
            self::fail('The bar is not allocated by interest.');
        } catch (ShiftRefused $shiftRefused) {
            self::assertSame(ShiftRefused::WRONG_MODE, $shiftRefused->reason);
        }

        try {
            new SimultaneousAllocation()->allocate([$desk], Shifts::at('09:00:00'));
            self::fail('The desk has started.');
        } catch (ShiftRefused $shiftRefused) {
            self::assertSame(ShiftRefused::CLOSED, $shiftRefused->reason);
        }
    }

    private function assertInvalid(string $message, Closure $allocation): void
    {
        try {
            $allocation();
            self::fail('The allocation is refused.');
        } catch (InvalidShift $invalidShift) {
            self::assertSame($message, $invalidShift->getMessage());
        }
    }
}
