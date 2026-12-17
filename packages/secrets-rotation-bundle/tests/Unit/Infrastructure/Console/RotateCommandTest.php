<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Infrastructure\Console;

use Phil\SecretsRotationBundle\Infrastructure\Console\RotateCommand;
use Phil\SecretsRotationBundle\Tests\Fixtures\Rings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(RotateCommand::class)]
final class RotateCommandTest extends TestCase
{
    public function testARotationGoesAsFarAsItCan(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new RotateCommand($rings->rotator));
        $rings->rotator->initialize('cookies');
        $rings->rotator->initialize('payments');

        self::assertSame(Command::SUCCESS, $tester->execute(['secret' => 'cookies']));
        self::assertSame("cookies: version 2 signs\n", $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute(['secret' => 'payments']));
        self::assertSame("payments: version 1 signs; key 2 is pending (key 2 waits to be placed, then staged)\n", $tester->getDisplay());
        self::assertFalse($rings->leaks($tester->getDisplay()));
    }

    public function testEachStepCanBeTakenAlone(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new RotateCommand($rings->rotator));
        $rings->rotator->initialize('cookies');

        $tester->execute(['secret' => 'cookies', '--step' => 'create']);
        self::assertSame("cookies: version 1 signs; key 2 is pending\n", $tester->getDisplay());
        $tester->execute(['secret' => 'cookies', '--step' => 'stage']);
        self::assertSame("cookies: version 1 signs; key 2 is staged\n", $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute(['secret' => 'cookies', '--step' => 'test']));
        self::assertSame("cookies: key 2 passed its tests\n", $tester->getDisplay());
        $tester->execute(['secret' => 'cookies', '--step' => 'promote']);
        self::assertSame("cookies: version 2 signs\n", $tester->getDisplay());
        $rings->clock->modify('+8 days');
        $tester->execute(['secret' => 'cookies', '--step' => 'retire']);
        self::assertSame("cookies: version 2 signs\n", $tester->getDisplay());
        self::assertCount(1, $rings->rotator->ring('cookies')->keys());
        self::assertFalse($rings->leaks($tester->getDisplay()));
    }

    public function testARefusedKeyFailsTheTestAndTheRotation(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new RotateCommand($rings->rotator));
        $rings->rotator->initialize('tested');
        $rings->tester->refusal = 'rejected';

        self::assertSame(Command::FAILURE, $tester->execute(['secret' => 'tested']));
        self::assertSame("tested: version 1 signs; key 2 is staged (scripted: rejected)\n", $tester->getDisplay());
        self::assertSame(Command::FAILURE, $tester->execute(['secret' => 'tested', '--step' => 'test']));
        self::assertSame("tested: key 2 was refused: scripted: rejected\n", $tester->getDisplay());
    }

    public function testAnUnknownStepOrAStepThatCannotBeTakenIsRefused(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new RotateCommand($rings->rotator));

        self::assertSame('One step only: create, stage, test, promote, retire', new RotateCommand($rings->rotator)->getDefinition()->getOption('step')->getDescription());
        self::assertSame(Command::INVALID, $tester->execute(['secret' => 'cookies', '--step' => 'finish']));
        self::assertSame("The step is one of create, stage, test, promote, retire.\n", $tester->getDisplay());
        self::assertSame(Command::FAILURE, $tester->execute(['secret' => 'cookies']));
        self::assertSame("The store holds no key ring for secret \"cookies\" yet: initialize it first.\n", $tester->getDisplay());
    }
}
