<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Infrastructure\Console;

use Phil\SecretsRotationBundle\Infrastructure\Console\StatusCommand;
use Phil\SecretsRotationBundle\Tests\Fixtures\Rings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(StatusCommand::class)]
final class StatusCommandTest extends TestCase
{
    public function testEachSecretShowsItsAgeAndRotation(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new StatusCommand($rings->rotator));
        $rings->rotator->initialize('cookies');
        $rings->rotator->initialize('payments');
        $rings->rotator->compromise('payments');
        $rings->rotator->initialize('tested');
        $rings->rotator->create('tested');
        $rings->clock->modify('+30 days');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame(<<<'TXT'
            +----------+---------+------------+------------------+----------+------+-------------+
            | Secret   | Version | Age (days) | Due              | Rotation | Keys | Compromised |
            +----------+---------+------------+------------------+----------+------+-------------+
            | cookies  | 1       | 30         | 2026-12-31 (due) |          | 1    | 0           |
            | payments | 2       | 30         | on demand        |          | 2    | 1           |
            | tested   | 1       | 30         | on demand        | pending  | 2    | 0           |
            +----------+---------+------------+------------------+----------+------+-------------+

            TXT, $tester->getDisplay());

        $rings->clock->modify('+8 days');

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('| cookies  | 1       | 38         | 2026-12-31 (overdue) |', $tester->getDisplay());
        self::assertStringContainsString('| payments | 2       | 38         | on demand            |', $tester->getDisplay());
        self::assertFalse($rings->leaks($tester->getDisplay()));
    }

    public function testASecretNotYetInitializedIsShownAsSuch(): void
    {
        $tester = new CommandTester(new StatusCommand(new Rings()->rotator));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('| cookies  | not initialized |            |     |          |      |             |', $tester->getDisplay());
    }
}
