<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Infrastructure\Console;

use Phil\SecretsRotation\Contract\RewrapProgressInterface;
use Phil\SecretsRotation\Exception\InvalidKeyRing;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\RetirementPolicy;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretDefinition;
use Phil\SecretsRotation\Store\InMemoryKeyRingStore;
use Phil\SecretsRotationBundle\Infrastructure\Console\CompromiseCommand;
use Phil\SecretsRotationBundle\Tests\Fixtures\Rings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(CompromiseCommand::class)]
final class CompromiseCommandTest extends TestCase
{
    public function testTheCurrentKeyIsReplacedOnceConfirmed(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new CompromiseCommand($rings->rotator, $rings->inventory));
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
        $tester = new CommandTester(new CompromiseCommand($rings->rotator, $rings->inventory));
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
        $tester = new CommandTester(new CompromiseCommand($rings->rotator, $rings->inventory));
        $rings->rotator->initialize('cookies');
        $rings->rotator->compromise('cookies');
        $rings->rotator->initialize('payments');

        self::assertSame(Command::SUCCESS, $tester->execute(['secrets' => ['cookies'], '--whole-ring' => true, '--force' => true]));
        self::assertSame("cookies: version 3 signs; 2 keys compromised\n", $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute(['--all' => true, '--force' => true]));
        self::assertSame("cookies: version 4 signs; 3 keys compromised\npayments: version 2 signs; 1 keys compromised\n", $tester->getDisplay());
    }

    public function testADamagedRingLeavesNoOtherSecretWithItsLeakedKeys(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new CompromiseCommand($rings->rotator, $rings->inventory));

        foreach ($rings->inventory->names() as $secret) {
            $rings->rotator->initialize($secret);
        }

        $rings->store->failures = ['payments' => InvalidKeyRing::because('the key ring of secret "payments" does not read')];

        self::assertSame(Command::FAILURE, $tester->execute(['--all' => true, '--force' => true]));
        $display = $this->line($tester);
        self::assertStringStartsWith('cookies: version 2 signs; 1 keys compromised payments: NOT compromised, its keys still serve: The key ring of secret "payments" does not read. tested: version 2 signs; 1 keys compromised', $display);
        self::assertStringEndsWith('1 of 3 secrets still serve their leaked keys. Once the cause is fixed, run: bin/console phil:secrets-rotation:compromise payments --whole-ring', $display);

        self::assertSame(Command::FAILURE, $tester->execute(['secrets' => ['payments', 'missing', 'tested'], '--force' => true]));
        self::assertStringEndsWith('2 of 3 secrets still serve their leaked keys. Once the cause is fixed, run: bin/console phil:secrets-rotation:compromise payments missing', $this->line($tester));
        self::assertSame(3, $rings->rotator->ring('tested')->current()->version);

        self::assertSame(Command::FAILURE, $tester->execute(['secrets' => ['payments'], '--whole-ring' => true, '--force' => true]));
        self::assertStringEndsWith('compromise payments --whole-ring', $this->line($tester));
    }

    public function testALeakedKeyReplacedMeanwhileIsCompromisedAgainWithItsWholeRing(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new CompromiseCommand($rings->rotator, $rings->inventory));
        $rings->rotator->initialize('cookies');
        $rings->rotator->create('cookies');
        $rings->rotator->stage('cookies');

        $rings->store->beforeSave = static fn (): KeyRing => $rings->rotator->promote('cookies');

        self::assertSame(Command::FAILURE, $tester->execute(['secrets' => ['cookies'], '--force' => true]));
        self::assertStringEndsWith('compromise cookies --whole-ring', $this->line($tester));
    }

    public function testAListenerThatFailsIsToldApartFromAnUntouchedSecret(): void
    {
        $rings = new Rings();
        $rings->rotator->initialize('cookies');

        $dispatcher = self::createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willThrowException(new RuntimeException('witness'));
        $tester = new CommandTester(new CompromiseCommand(new Rotator($rings->inventory, $rings->store, $rings->clock, $dispatcher), $rings->inventory));

        self::assertSame(Command::FAILURE, $tester->execute(['secrets' => ['cookies'], '--force' => true]));
        self::assertStringStartsWith("cookies: version 2 signs; 1 keys compromised\ncookies: compromised, but a listener failed: Secret \"cookies\": RuntimeException thrown at ", $tester->getDisplay());
        self::assertStringNotContainsString('witness', $tester->getDisplay());
        self::assertStringNotContainsString('still serve', $tester->getDisplay());
    }

    public function testWhatTheCompromisedKeysWroteIsRecalled(): void
    {
        $inventory = new Inventory(
            new SecretDefinition('seeds', RetirementPolicy::afterRewrap(), rewrap: self::createStub(RewrapProgressInterface::class)),
            new SecretDefinition('blocked', RetirementPolicy::forever()),
        );
        $rotator = new Rotator($inventory, new InMemoryKeyRingStore(), new MockClock('2026-12-01 00:00:00'));
        $rotator->initialize('seeds');
        $rotator->initialize('blocked');

        $tester = new CommandTester(new CompromiseCommand($rotator, $inventory));

        self::assertSame(Command::SUCCESS, $tester->execute(['--all' => true, '--force' => true]));
        self::assertSame(<<<'TXT'
            seeds: version 2 signs; 1 keys compromised
            seeds: encrypt again what the compromised keys encrypted
            blocked: version 2 signs; 1 keys compromised
            blocked: keep searching under the compromised keys, with KeyRings::readingMaterials()

            TXT, $tester->getDisplay());
    }

    public function testSecretsAndAllAreOneOrTheOther(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new CompromiseCommand($rings->rotator, $rings->inventory));

        self::assertSame(Command::INVALID, $tester->execute([]));
        self::assertStringContainsString('Name the compromised secrets, or give --all.', $tester->getDisplay());
        self::assertSame(Command::INVALID, $tester->execute(['secrets' => ['cookies'], '--all' => true]));
        self::assertSame(Command::FAILURE, $tester->execute(['secrets' => ['cookies'], '--force' => true]));
        self::assertStringContainsString('The store holds no key ring for secret "cookies" yet', $tester->getDisplay());
    }

    private function line(CommandTester $tester): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }
}
