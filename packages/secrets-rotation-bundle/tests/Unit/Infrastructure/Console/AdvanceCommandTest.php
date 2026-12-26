<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Infrastructure\Console;

use Phil\SecretsRotationBundle\Application\SecretsAdvancer;
use Phil\SecretsRotationBundle\Infrastructure\Console\AdvanceCommand;
use Phil\SecretsRotationBundle\Tests\Fixtures\Rings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(AdvanceCommand::class)]
final class AdvanceCommandTest extends TestCase
{
    public function testEverySecretIsInitializedThenAdvancedWhenDue(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new AdvanceCommand(new SecretsAdvancer($rings->rotator, $rings->inventory)));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('On a first installation, run "phil:secrets-rotation:advance --init" once', $tester->getDisplay());
        self::assertFalse($rings->rotator->hasRings());

        self::assertSame(Command::SUCCESS, $tester->execute(['--init' => true]));
        self::assertSame("cookies: initialized; version 1 signs\npayments: initialized; version 1 signs\ntested: initialized; version 1 signs\n", $tester->getDisplay());

        $rings->clock->modify('+31 days');

        self::assertSame(Command::SUCCESS, $tester->execute(['secrets' => ['cookies', 'payments']]));
        self::assertSame("cookies: created, staged, promoted; version 2 signs\npayments: nothing due; version 1 signs\n", $tester->getDisplay());
        self::assertFalse($rings->leaks($tester->getDisplay()));
    }

    public function testARefusalAndAFailureFailTheCommand(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new AdvanceCommand(new SecretsAdvancer($rings->rotator, $rings->inventory)));
        $rings->rotator->initialize('tested');
        $rings->rotator->create('tested');
        $rings->tester->refusal = 'rejected';

        self::assertSame(Command::FAILURE, $tester->execute(['secrets' => ['tested']]));
        self::assertSame("tested: staged, refused (scripted: rejected); version 1 signs\n", $tester->getDisplay());

        $rings->tester->refusal = null;

        self::assertSame(Command::FAILURE, $tester->execute(['secrets' => ['missing', 'tested']]));
        self::assertSame("missing: The inventory declares no secret \"missing\".\ntested: promoted, retired; version 2 signs\n", $tester->getDisplay());
    }
}
