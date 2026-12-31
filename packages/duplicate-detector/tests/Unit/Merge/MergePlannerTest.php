<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit\Merge;

use Phil\DuplicateDetector\Exception\InvalidMerge;
use Phil\DuplicateDetector\Limits;
use Phil\DuplicateDetector\Merge\FieldDecision;
use Phil\DuplicateDetector\Merge\MergePlan;
use Phil\DuplicateDetector\Merge\MergePlanner;
use Phil\DuplicateDetector\Record;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MergePlanner::class)]
#[CoversClass(MergePlan::class)]
#[CoversClass(FieldDecision::class)]
#[CoversClass(InvalidMerge::class)]
#[UsesClass(Record::class)]
#[UsesClass(Limits::class)]
final class MergePlannerTest extends TestCase
{
    public function testSharedAndSingleValuesAreKeptAndConflictsWaitForAPerson(): void
    {
        $survivor = new Record('a', ['name' => 'Marie Curie', 'email' => null, 'city' => 'Paris', 'phone' => '']);
        $other = new Record('b', ['name' => 'Marie Curie', 'email' => 'm@example.org', 'city' => 'Varsovie', 'note' => 'Prix Nobel']);

        $plan = new MergePlanner()->plan($survivor, [$other]);

        self::assertSame('a', $plan->survivor);
        self::assertSame(['b'], $plan->merged);
        self::assertSame([$survivor, $other], $plan->originals);
        self::assertSame(['name', 'email', 'city', 'phone', 'note'], array_map(static fn (FieldDecision $decision): string => $decision->field, $plan->fields));
        self::assertSame(['name' => 'Marie Curie', 'email' => 'm@example.org', 'city' => 'Paris', 'phone' => null, 'note' => 'Prix Nobel'], $plan->record()->fields);
        self::assertSame('a', $plan->record()->id);

        [$name, $email, $city, $phone, $note] = $plan->fields;
        self::assertSame(['a', false, false], [$name->from, $name->conflict, $name->chosen]);
        self::assertSame(['b', false], [$email->from, $email->conflict]);
        self::assertSame(['a' => null, 'b' => 'm@example.org'], $email->values);
        self::assertSame(['a', true, false], [$city->from, $city->conflict, $city->chosen]);
        self::assertSame(['a' => 'Paris', 'b' => 'Varsovie'], $city->values);
        self::assertTrue($city->isUnresolved());
        self::assertSame([null, null, false], [$phone->from, $phone->value, $phone->conflict]);
        self::assertSame('b', $note->from);

        self::assertSame([$city], $plan->conflicts());
        self::assertSame([$city], $plan->unresolved());
        self::assertFalse($plan->isResolved());
    }

    public function testAChoiceResolvesAConflict(): void
    {
        $plan = new MergePlanner()->plan(
            new Record('a', ['city' => 'Paris', 'name' => 'Marie']),
            [new Record('b', ['city' => 'Varsovie', 'name' => 'Marie']), new Record('c', ['city' => 'Paris'])],
            ['city' => 'b', 'name' => 'c'],
        );

        [$city, $name] = $plan->fields;
        self::assertSame(['Varsovie', 'b', true, true, false], [$city->value, $city->from, $city->conflict, $city->chosen, $city->isUnresolved()]);
        self::assertSame([null, 'c', false, true], [$name->value, $name->from, $name->conflict, $name->chosen]);
        self::assertSame(['a' => 'Marie', 'b' => 'Marie', 'c' => null], $name->values);
        self::assertSame([$city], $plan->conflicts());
        self::assertSame([], $plan->unresolved());
        self::assertTrue($plan->isResolved());
        self::assertSame(['b', 'c'], $plan->merged);
    }

    public function testAFieldEmptiedOnPurposeIsNotFilledAgain(): void
    {
        $emptied = new Record('a', ['email' => null, 'city' => null], ['email']);
        $old = new Record('b', ['email' => 'old@example.org', 'city' => 'Lyon']);

        foreach ([[$emptied, $old], [$old, $emptied]] as [$survivor, $merged]) {
            $plan = new MergePlanner()->plan($survivor, [$merged]);
            [$email, $city] = $plan->fields;

            self::assertSame([null, 'a', true, false, ['a']], [$email->value, $email->from, $email->conflict, $email->chosen, $email->clearedBy]);
            self::assertTrue($email->isCleared());
            self::assertSame([$email], $plan->unresolved());
            self::assertSame(['Lyon', 'b', false, []], [$city->value, $city->from, $city->conflict, $city->clearedBy]);
            self::assertFalse($city->isCleared());
            self::assertSame(['email' => null, 'city' => 'Lyon'], $plan->record()->fields);
            self::assertSame(['email'], $plan->record()->cleared);
        }
    }

    public function testAPersonMayStillTakeTheValueOfAnotherRecord(): void
    {
        $plan = new MergePlanner()->plan(new Record('a', [], ['email']), [new Record('b', ['email' => 'new@example.org'])], ['email' => 'b']);

        self::assertSame(['new@example.org', 'b', true, ['a']], [$plan->fields[0]->value, $plan->fields[0]->from, $plan->fields[0]->chosen, $plan->fields[0]->clearedBy]);
        self::assertSame([], $plan->record()->cleared);
        self::assertTrue($plan->isResolved());
    }

    public function testAFieldEmptiedByEveryRecordIsNoConflict(): void
    {
        $plan = new MergePlanner()->plan(new Record('a', [], ['email']), [new Record('b', ['email' => ' '], ['email'])]);

        self::assertSame([['a', 'b'], false], [$plan->fields[0]->clearedBy, $plan->fields[0]->conflict]);
        self::assertSame(['email'], $plan->record()->cleared);
    }

    public function testChoosingAnEmptyValueEmptiesTheFieldForTheNextMerge(): void
    {
        $empty = new Record('a', ['email' => ' ', 'phone' => null]);
        $filled = new Record('b', ['email' => 'old@example.org', 'phone' => '']);

        self::assertSame(['email'], new MergePlanner()->plan($empty, [$filled], ['email' => 'a', 'phone' => 'a'])->record()->cleared);
        self::assertSame([], new MergePlanner()->plan($empty, [new Record('c', [])])->record()->cleared);
    }

    public function testWithoutASurvivorValueTheFirstMergedValueIsProposed(): void
    {
        $plan = new MergePlanner()->plan(new Record('a', ['city' => ' ']), [new Record('b', ['city' => 'Lyon']), new Record('c', ['city' => 'Paris'])]);

        self::assertSame(['Lyon', 'b', true], [$plan->fields[0]->value, $plan->fields[0]->from, $plan->fields[0]->conflict]);
    }

    public function testTheSameValueTwiceIsNoConflict(): void
    {
        $plan = new MergePlanner()->plan(new Record('a', ['city' => 'Lyon']), [new Record('b', ['city' => 'Lyon']), new Record('c', [])]);

        self::assertFalse($plan->fields[0]->conflict);
        self::assertSame([], $plan->conflicts());
        self::assertTrue($plan->isResolved());
    }

    public function testNumericIdentifiersStayStrings(): void
    {
        $plan = new MergePlanner()->plan(new Record('12', ['city' => 'Lyon']), [new Record('7', ['city' => 'Paris'])], ['city' => '7']);

        self::assertSame(['Paris', '7'], [$plan->fields[0]->value, $plan->fields[0]->from]);
        self::assertSame('12', $plan->survivor);
        self::assertSame(['7'], $plan->merged);
    }

    public function testAMergeTakesOneToTheBoundOfRecords(): void
    {
        $planner = new MergePlanner(new Limits(merge: 2));

        self::assertCount(2, $planner->plan(new Record('a', []), [new Record('b', []), new Record('c', [])])->merged);

        try {
            $planner->plan(new Record('a', []), []);
            self::fail('A merge of nothing was planned.');
        } catch (InvalidMerge $invalidMerge) {
            self::assertSame('A merge takes 1 to 2 records into the survivor; got 0.', $invalidMerge->getMessage());
        }

        $this->expectException(InvalidMerge::class);
        $this->expectExceptionMessageIsOrContains('A merge takes 1 to 2 records into the survivor; got 3.');

        $planner->plan(new Record('a', []), [new Record('b', []), new Record('c', []), new Record('d', [])]);
    }

    public function testTwentyRecordsByDefault(): void
    {
        $merged = [];

        for ($index = 0; $index < 20; ++$index) {
            $merged[] = new Record('m'.$index, []);
        }

        self::assertCount(20, new MergePlanner()->plan(new Record('a', []), $merged)->merged);

        $this->expectException(InvalidMerge::class);

        new MergePlanner()->plan(new Record('a', []), [...$merged, new Record('m20', [])]);
    }

    public function testTheSurvivorIsNotMergedIntoItself(): void
    {
        $this->expectException(InvalidMerge::class);
        $this->expectExceptionMessageIsOrContains('The record "a" is twice in the merge.');

        new MergePlanner()->plan(new Record('a', []), [new Record('b', []), new Record('a', [])]);
    }

    public function testAChoiceNamesAFieldOfTheMerge(): void
    {
        $this->expectException(InvalidMerge::class);
        $this->expectExceptionMessageIsOrContains('No record of the merge has the field "phone".');

        new MergePlanner()->plan(new Record('a', ['city' => 'Lyon']), [new Record('b', [])], ['city' => 'a', 'phone' => 'b']);
    }

    public function testAChoiceNamesARecordOfTheMerge(): void
    {
        $this->expectException(InvalidMerge::class);
        $this->expectExceptionMessageIsOrContains('The record "z" chosen for the field "city" is not in the merge.');

        new MergePlanner()->plan(new Record('a', ['city' => 'Lyon']), [new Record('b', [])], ['city' => 'z']);
    }
}
