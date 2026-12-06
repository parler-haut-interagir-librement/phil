<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Infrastructure\Console;

use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Infrastructure\Console\MaintainCommand;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(MaintainCommand::class)]
final class MaintainCommandTest extends TestCase
{
    private World $world;

    private Idea $idea;

    private Consultation $consultation;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->idea = $this->world->idea();
        $this->consultation = $this->world->consultations->open('mod', 'product', 'Which?', [$this->idea->id(), $this->world->idea()->id()], ConsultationBallot::Single, $this->world->clock->now()->modify('+1 hour'));
        $this->world->clock->modify('+2 hours');
    }

    public function testEveryPartRunsWhenNoneIsNamed(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('2 Hot keys refreshed, 1 consultations closed.', $tester->getDisplay());
        self::assertEquals($this->world->clock->now(), $this->world->fresh($this->idea)->keyRefreshedAt());
        self::assertFalse($this->world->freshConsultation($this->consultation)->isOpen());
        self::assertSame(MaintainCommand::NAME, new Command(MaintainCommand::NAME, new MaintainCommand($this->world->maintenance))->getName());
        self::assertSame('phil:ideas:maintain', MaintainCommand::NAME);
    }

    public function testEachPartRunsAlone(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['--keys' => true, '--limit' => 1]));
        self::assertStringContainsString('1 Hot keys refreshed, 0 consultations closed.', $tester->getDisplay());
        self::assertTrue($this->world->freshConsultation($this->consultation)->isOpen());

        self::assertSame(Command::SUCCESS, $tester->execute(['--consultations' => true]));
        self::assertStringContainsString('0 Hot keys refreshed, 1 consultations closed.', $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute(['--keys' => true, '--consultations' => true]));
        self::assertStringContainsString('2 Hot keys refreshed, 0 consultations closed.', $tester->getDisplay());
    }

    public function testWithoutConsultations(): void
    {
        $tester = new CommandTester(new Command(MaintainCommand::NAME, new MaintainCommand($this->world->maintenance)));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('2 Hot keys refreshed, 0 consultations closed.', $tester->getDisplay());
        self::assertTrue($this->world->freshConsultation($this->consultation)->isOpen());
    }

    public function testFiveHundredKeysByDefault(): void
    {
        for ($n = 0; $n < 499; ++$n) {
            $this->world->idea();
        }

        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['--keys' => true]));
        self::assertStringContainsString('500 Hot keys refreshed, 0 consultations closed.', $tester->getDisplay());
    }

    public function testABadLimitIsRefused(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['--limit' => 0]));
        self::assertStringContainsString('A batch handles 1 to 1000 rows.', $tester->getDisplay());
        self::assertTrue($this->world->freshConsultation($this->consultation)->isOpen());
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new Command(MaintainCommand::NAME, new MaintainCommand($this->world->maintenance, $this->world->consultations)));
    }
}
