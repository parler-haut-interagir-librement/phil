<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Infrastructure\Console;

use Phil\SecretsRotationBundle\Infrastructure\Console\CompromiseCommand;
use Phil\SecretsRotationBundle\Tests\Fixtures\Rings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(CompromiseCommand::class)]
final class CompromiseCommandTest extends TestCase
{
    public function testTheCurrentKeyIsReplacedOnceConfirmed(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new CompromiseCommand($rings->rotator));
        $rings->rotator->initialize('cookies');
        $rings->rotator->create('cookies');
        $rings->rotator->stage('cookies');

        $leaked = $rings->rotator->promote('cookies')->current()->material();
        $rings->rotator->initialize('payments');
        $tester->setInputs(['yes']);

        self::assertSame(Command::SUCCESS, $tester->execute(['secrets' => ['cookies', 'payments']]));
        self::assertStringContainsString('Compromise cookies, payments? What their keys signed is refused at once.', $tester->getDisplay());
        self::assertStringEndsWith("cookies: version 3 signs; 1 keys compromised\npayments: version 2 signs; 1 keys compromised\n", $tester->getDisplay());
        self::assertCount(2, $rings->rotator->ring('cookies')->materials(), 'The previous key, not leaked, still verifies.');
        self::assertNotContains($leaked, $rings->rotator->ring('cookies')->materials());
        self::assertFalse($rings->leaks($tester->getDisplay()));
    }

    public function testNothingIsCompromisedWithoutConfirmation(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new CompromiseCommand($rings->rotator));
        $rings->rotator->initialize('cookies');
        $tester->setInputs(['no']);

        self::assertSame(Command::FAILURE, $tester->execute(['secrets' => ['cookies']]));
        self::assertStringEndsWith("Nothing was compromised.\n", $tester->getDisplay());
        self::assertSame(1, $rings->rotator->ring('cookies')->current()->version);

        self::assertSame(Command::FAILURE, $tester->execute(['secrets' => ['cookies']], ['interactive' => false]));
        self::assertSame(1, $rings->rotator->ring('cookies')->current()->version);
    }

    public function testAWholeRingOrTheWholeInventory(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new CompromiseCommand($rings->rotator));
        $rings->rotator->initialize('cookies');
        $rings->rotator->compromise('cookies');
        $rings->rotator->initialize('payments');

        self::assertSame(Command::SUCCESS, $tester->execute(['secrets' => ['cookies'], '--whole-ring' => true, '--force' => true]));
        self::assertSame("cookies: version 3 signs; 2 keys compromised\n", $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute(['--all' => true, '--force' => true]));
        self::assertSame("cookies: version 4 signs; 3 keys compromised\npayments: version 2 signs; 1 keys compromised\n", $tester->getDisplay());
    }

    public function testSecretsAndAllAreOneOrTheOther(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new CompromiseCommand($rings->rotator));

        self::assertSame(Command::INVALID, $tester->execute([]));
        self::assertStringContainsString('Name the compromised secrets, or give --all.', $tester->getDisplay());
        self::assertSame(Command::INVALID, $tester->execute(['secrets' => ['cookies'], '--all' => true]));
        self::assertSame(Command::FAILURE, $tester->execute(['secrets' => ['cookies'], '--force' => true]));
        self::assertStringContainsString('The store holds no key ring for secret "cookies" yet', $tester->getDisplay());
    }
}
