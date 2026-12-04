<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\Milestones\CounterKind;
use Phil\Milestones\Goal;
use Phil\Milestones\Milestone;
use Phil\MilestonesBundle\Application\Exception\InvalidGoalDefinition;
use Phil\MilestonesBundle\Application\GoalDefinition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GoalDefinition::class)]
#[CoversClass(InvalidGoalDefinition::class)]
final class GoalDefinitionTest extends TestCase
{
    private function goal(CounterKind $counter = CounterKind::People): Goal
    {
        return new Goal('members', $counter, [new Milestone('ten', 10), new Milestone('fifty', 50)]);
    }

    public function testAGoalShowsItsLabelsAndItsIdentifiersForTheOthers(): void
    {
        $definition = new GoalDefinition($this->goal(), labels: ['ten' => 'Ten members']);

        self::assertSame('members', $definition->id());
        self::assertSame('Ten members', $definition->label('ten'));
        self::assertSame('fifty', $definition->label('fifty'));
        self::assertSame(['ten' => 'Ten members'], $definition->labels);
        self::assertFalse($definition->countsDays());
        self::assertNull($definition->start);
    }

    public function testAGoalThatCountsDaysKeepsItsStart(): void
    {
        $start = new DateTimeImmutable('2026-12-01 00:00 America/Toronto');
        $definition = new GoalDefinition($this->goal(CounterKind::Day), $start);

        self::assertTrue($definition->countsDays());
        self::assertSame($start, $definition->start);
    }

    public function testAGoalThatCountsDaysNeedsAStart(): void
    {
        $this->expectException(InvalidGoalDefinition::class);
        $this->expectExceptionMessageIs('The goal "members" counts day: it needs a start.');

        new GoalDefinition($this->goal(CounterKind::Day));
    }

    public function testAnotherGoalTakesNoStart(): void
    {
        $this->expectException(InvalidGoalDefinition::class);
        $this->expectExceptionMessageIs('The goal "members" counts people: it takes no start.');

        new GoalDefinition($this->goal(), new DateTimeImmutable('2026-12-01'));
    }

    public function testALabelNamesAMilestoneOfTheGoal(): void
    {
        $this->expectException(InvalidGoalDefinition::class);
        $this->expectExceptionMessageIs('The goal "members" holds no milestone "nope" to label.');

        new GoalDefinition($this->goal(), labels: ['nope' => 'Nope']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongLabels(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'too long' => [str_repeat('é', GoalDefinition::MAX_LABEL_LENGTH + 1)];
    }

    #[DataProvider('wrongLabels')]
    public function testALabelHoldsOneToTwoHundredCharacters(string $label): void
    {
        $this->expectException(InvalidGoalDefinition::class);
        $this->expectExceptionMessageIs('The label of the milestone "ten" holds 1 to 200 characters.');

        new GoalDefinition($this->goal(), labels: ['ten' => $label]);
    }

    public function testALabelOfTwoHundredCharactersIsKept(): void
    {
        $label = str_repeat('é', GoalDefinition::MAX_LABEL_LENGTH);

        self::assertSame($label, new GoalDefinition($this->goal(), labels: ['ten' => $label])->label('ten'));
    }
}
