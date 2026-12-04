<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Infrastructure;

use Phil\Milestones\Unlocks;
use Phil\MilestonesBundle\Application\Milestones;
use Phil\MilestonesBundle\Domain\ValueObject\GoalState;
use Phil\MilestonesBundle\Infrastructure\Console\AdvanceGoalsCommand;
use Phil\MilestonesBundle\Infrastructure\Console\CloseGoalCommand;
use Phil\MilestonesBundle\Infrastructure\Console\SetCounterCommand;
use Phil\MilestonesBundle\Infrastructure\Console\ShowGoalCommand;
use Phil\MilestonesBundle\Infrastructure\Console\UnlockMilestoneCommand;
use Phil\MilestonesBundle\Tests\Unit\Fixture\Goals;
use Phil\MilestonesBundle\Tests\Unit\Fixture\InMemoryGoalStates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(AdvanceGoalsCommand::class)]
#[CoversClass(CloseGoalCommand::class)]
#[CoversClass(SetCounterCommand::class)]
#[CoversClass(ShowGoalCommand::class)]
#[CoversClass(UnlockMilestoneCommand::class)]
final class CommandsTest extends TestCase
{
    private MockClock $clock;

    private InMemoryGoalStates $states;

    private Milestones $milestones;

    private Application $application;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-01 15:00:00 UTC');
        $this->states = new InMemoryGoalStates();
        $this->milestones = new Milestones(Goals::catalog(), $this->states, $this->clock);
        $this->application = new Application();

        foreach ([AdvanceGoalsCommand::class, CloseGoalCommand::class, SetCounterCommand::class, ShowGoalCommand::class, UnlockMilestoneCommand::class] as $command) {
            $this->application->addCommand(new $command($this->milestones));
        }
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{int, string}
     */
    private function execute(string $name, array $input = []): array
    {
        $tester = new CommandTester($this->application->find($name));
        $status = $tester->execute($input);

        return [$status, preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? ''];
    }

    public function testTheCommandsBearTheirNames(): void
    {
        foreach ([AdvanceGoalsCommand::NAME, CloseGoalCommand::NAME, SetCounterCommand::NAME, ShowGoalCommand::NAME, UnlockMilestoneCommand::NAME] as $name) {
            self::assertSame($name, $this->application->find($name)->getName());
        }
    }

    public function testAdvancingEveryGoalSaysHowManyMilestonesUnlocked(): void
    {
        $this->clock->modify('2026-12-03 12:00:00 UTC');

        self::assertSame([Command::SUCCESS, ' [OK] 1 milestones unlocked. '], $this->execute('phil:milestones:advance'));
    }

    public function testAdvancingOneGoalSaysWhereItStands(): void
    {
        $this->clock->modify('2026-12-06 12:00:00 UTC');

        self::assertSame([Command::SUCCESS, ' [OK] The goal "days" stands at 6, with 2 milestones unlocked. '], $this->execute('phil:milestones:advance', ['goal' => 'days']));
    }

    public function testAdvancingAnUnknownGoalFails(): void
    {
        self::assertSame([Command::FAILURE, ' [ERROR] No goal is named "nope". '], $this->execute('phil:milestones:advance', ['goal' => 'nope']));
    }

    public function testSettingACounterSaysWhereItStands(): void
    {
        self::assertSame([Command::SUCCESS, ' [OK] The goal "pledges" stands at 160, with 2 milestones unlocked. '], $this->execute('phil:milestones:set', ['goal' => 'pledges', 'value' => '160']));
        self::assertSame(160, $this->states->state('pledges')->value);
        self::assertSame(Command::SUCCESS, $this->execute('phil:milestones:set', ['goal' => 'pledges', 'value' => '0'])[0]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notCounts(): iterable
    {
        yield 'negative' => ['-1'];
        yield 'decimal' => ['1.5'];
        yield 'word' => ['ten'];
        yield 'too large' => ['9999999999999999999'];
        yield 'leading zero' => ['007'];
        yield 'trailing line' => ["7\n"];
        yield 'empty' => [''];
    }

    #[DataProvider('notCounts')]
    public function testACounterValueIsAWholeNumber(string $value): void
    {
        [$status, $display] = $this->execute('phil:milestones:set', ['goal' => 'pledges', 'value' => $value]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('The counter value is a whole number, 0 or more; "'.preg_replace('/\s+/', ' ', $value).'" is not.', $display);
        self::assertSame(0, $this->states->saves);
    }

    public function testEighteenDigitsReachTheCounterBounds(): void
    {
        [$status, $display] = $this->execute('phil:milestones:set', ['goal' => 'pledges', 'value' => '999999999999999999']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('stays from 0 to', $display);
    }

    public function testALongWrongValueIsCutInTheMessage(): void
    {
        self::assertStringContainsString('"'.str_repeat('x', 40).'" is not', $this->execute('phil:milestones:set', ['goal' => 'pledges', 'value' => str_repeat('x', 50)])[1]);
    }

    public function testSettingTheCounterOfAGoalThatCountsDaysFails(): void
    {
        self::assertSame(Command::FAILURE, $this->execute('phil:milestones:set', ['goal' => 'days', 'value' => '3'])[0]);
    }

    public function testUnlockingAndRevokingAMilestone(): void
    {
        self::assertSame([Command::SUCCESS, ' [OK] The milestone "approved" of the goal "pledges" is unlocked. '], $this->execute('phil:milestones:unlock', ['goal' => 'pledges', 'milestone' => 'approved']));
        self::assertSame([Command::SUCCESS, ' [OK] The milestone "approved" of the goal "pledges" is locked. '], $this->execute('phil:milestones:unlock', ['goal' => 'pledges', 'milestone' => 'approved', '--revoke' => true]));
        self::assertSame([], $this->milestones->progress('pledges')->unlocked());
    }

    public function testUnlockingAnUnknownMilestoneFails(): void
    {
        [$status, $display] = $this->execute('phil:milestones:unlock', ['goal' => 'pledges', 'milestone' => 'nope']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('[ERROR] The goal "pledges" holds no milestone "nope".', $display);
    }

    public function testUnlockingInAnUnknownGoalFails(): void
    {
        self::assertSame(Command::FAILURE, $this->execute('phil:milestones:unlock', ['goal' => 'nope', 'milestone' => 'ten'])[0]);
    }

    public function testClosingAGoal(): void
    {
        self::assertSame([Command::SUCCESS, ' [OK] The goal "pledges" is closed. '], $this->execute('phil:milestones:close', ['goal' => 'pledges']));
        self::assertTrue($this->milestones->progress('pledges')->unlocks->isClosed());
        self::assertSame([Command::FAILURE, ' [ERROR] No goal is named "nope". '], $this->execute('phil:milestones:close', ['goal' => 'nope']));
    }

    public function testShowingAGoalListsEachMilestoneWithItsState(): void
    {
        $this->milestones->set('pledges', 250);
        $this->clock->modify('+1 hour');
        $this->milestones->unlock('pledges', 'thousand');

        [$status, $display] = $this->execute('phil:milestones:show', ['goal' => 'pledges']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('pledges: 250 (amount)', $display);
        self::assertStringContainsString('Milestone Label Threshold Unlock Visibility State', $display);
        self::assertStringNotContainsString('closed', $display);
        self::assertStringContainsString('hundred A hundred 100 automatic published unlocked 2026-12-01 15:00 UTC', $display);
        self::assertStringContainsString('secret secret 150 automatic hidden unlocked 2026-12-01 15:00 UTC', $display);
        self::assertStringContainsString('approved approved 200 by_administration published awaiting approval', $display);
        self::assertStringContainsString('thousand thousand 1000 automatic published unlocked 2026-12-01 16:00 UTC', $display);
    }

    public function testShowingALockedMilestoneOfAClosedGoal(): void
    {
        $this->milestones->close('pledges');
        $display = $this->execute('phil:milestones:show', ['goal' => 'pledges'])[1];

        self::assertStringContainsString('pledges: 0 (amount), closed', $display);
        self::assertStringContainsString('approved approved 200 by_administration published locked', $display);

        $this->milestones->set('pledges', 1_000);
        $display = $this->execute('phil:milestones:show', ['goal' => 'pledges'])[1];

        self::assertStringContainsString('thousand thousand 1000 automatic published locked', $display);
        self::assertStringContainsString('approved approved 200 by_administration published awaiting approval', $display);
    }

    public function testShowingInTheTimeZoneOfTheClockStillWritesUtc(): void
    {
        $clock = new MockClock('2026-12-01 10:00:00', 'America/Toronto');
        $milestones = new Milestones(Goals::catalog(), $this->states, $clock);
        $milestones->set('pledges', 100);

        $application = new Application();
        $application->addCommand(new ShowGoalCommand($milestones));

        $tester = new CommandTester($application->find('phil:milestones:show'));
        $tester->execute(['goal' => 'pledges']);

        self::assertStringContainsString('unlocked 2026-12-01 15:00 UTC', $tester->getDisplay());
    }

    public function testShowingAnUnknownGoalFails(): void
    {
        self::assertSame([Command::FAILURE, ' [ERROR] No goal is named "nope". '], $this->execute('phil:milestones:show', ['goal' => 'nope']));
    }

    public function testShowingAGoalWhoseStoredCounterIsNegativeFails(): void
    {
        $this->states->states['pledges'] = new GoalState(-1, Unlocks::none());

        [$status, $display] = $this->execute('phil:milestones:show', ['goal' => 'pledges']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('[ERROR]', $display);
        self::assertStringContainsString('0 or more', $display);
    }

    public function testEveryCellOfARowIsText(): void
    {
        $definition = $this->milestones->goal('pledges');
        $row = new ReflectionMethod(ShowGoalCommand::class, 'row')->invoke(null, $definition, $this->milestones->progress('pledges'), $definition->goal->milestone('hundred'));

        self::assertSame(['hundred', 'A hundred', '100', 'automatic', 'published', 'locked'], $row);
    }
}
