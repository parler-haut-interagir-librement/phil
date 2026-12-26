<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Infrastructure\Console;

use DateInterval;
use Phil\SecretsRotation\Exception\InvalidKeyRing;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\RetirementPolicy;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretDefinition;
use Phil\SecretsRotationBundle\Infrastructure\Console\StatusCommand;
use Phil\SecretsRotationBundle\Tests\Fixtures\FaultyStore;
use Phil\SecretsRotationBundle\Tests\Fixtures\Rings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(StatusCommand::class)]
final class StatusCommandTest extends TestCase
{
    public function testEachSecretShowsItsAgeAndRotation(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new StatusCommand($rings->rotator, $rings->inventory));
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
        $rings = new Rings();
        $tester = new CommandTester(new StatusCommand($rings->rotator, $rings->inventory));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('| cookies  | not initialized |            |     |          |      |             |', $tester->getDisplay());
    }

    public function testTheStatusAsJsonHoldsNoKey(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new StatusCommand($rings->rotator, $rings->inventory));
        $rings->rotator->initialize('cookies');
        $rings->rotator->initialize('payments');
        $rings->rotator->compromise('payments');
        $rings->rotator->initialize('tested');
        $rings->rotator->create('tested');
        $rings->clock->modify('+30 days');

        self::assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));
        self::assertSame([
            'secrets' => [
                ['secret' => 'cookies', 'initialized' => true, 'version' => 1, 'age_days' => 30, 'due_at' => '2026-12-31T00:00:00+00:00', 'due' => true, 'overdue' => false, 'rotation' => null, 'keys' => 1, 'compromised_keys' => 0, 'rotations_left' => null],
                ['secret' => 'payments', 'initialized' => true, 'version' => 2, 'age_days' => 30, 'due_at' => null, 'due' => false, 'overdue' => false, 'rotation' => null, 'keys' => 2, 'compromised_keys' => 1, 'rotations_left' => null],
                ['secret' => 'tested', 'initialized' => true, 'version' => 1, 'age_days' => 30, 'due_at' => null, 'due' => false, 'overdue' => false, 'rotation' => 'pending', 'keys' => 2, 'compromised_keys' => 0, 'rotations_left' => null],
            ],
            'overdue' => false,
        ], json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR));
        self::assertFalse($rings->leaks($tester->getDisplay()));

        $rings->clock->modify('+8 days');

        self::assertSame(Command::FAILURE, $tester->execute(['--format' => 'json']));
        self::assertStringContainsString('"overdue": true', $tester->getDisplay());
        self::assertFalse($rings->leaks($tester->getDisplay()));
    }

    public function testARingThatDoesNotReadHidesNoOtherSecret(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new StatusCommand($rings->rotator, $rings->inventory));
        $rings->rotator->initialize('tested');
        $rings->store->failures = ['cookies' => InvalidKeyRing::because('damaged'), 'payments' => new RuntimeException('witness')];

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('| cookies  | unreadable: Damaged.', $tester->getDisplay());
        self::assertStringContainsString('| payments | unreadable: Secret "payments": RuntimeException thrown at ', $tester->getDisplay());
        self::assertStringContainsString('| tested   | 1  ', $tester->getDisplay());
        self::assertStringNotContainsString('witness', $tester->getDisplay());

        self::assertSame(Command::FAILURE, $tester->execute(['--format' => 'json']));
        $status = json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($status);
        self::assertIsArray($status['secrets']);
        self::assertSame(['secret' => 'cookies', 'error' => 'Damaged.'], $status['secrets'][0]);
        self::assertFalse($status['overdue']);
        self::assertCount(3, $status['secrets']);
    }

    public function testTheReasonSpansTheRowOfTheSecret(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new StatusCommand($rings->rotator, $rings->inventory));
        $rings->store->failures = ['cookies' => InvalidKeyRing::because('damaged')];

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertSame(<<<'TXT'
            +----------+-----------------+------------+------+----------+------+-------------+
            | Secret   | Version         | Age (days) | Due  | Rotation | Keys | Compromised |
            +----------+-----------------+------------+------+----------+------+-------------+
            | cookies  | unreadable: Damaged.                                                |
            | payments | not initialized |            |      |          |      |             |
            | tested   | not initialized |            |      |          |      |             |
            +----------+-----------------+------------+------+----------+------+-------------+

            TXT, $tester->getDisplay());
    }

    public function testASecretNamedWithDigitsOnly(): void
    {
        $inventory = new Inventory(new SecretDefinition('2026', RetirementPolicy::immediately()));
        $store = new FaultyStore();
        $store->failures = ['2026' => InvalidKeyRing::because('damaged')];

        $tester = new CommandTester(new StatusCommand(new Rotator($inventory, $store, new MockClock()), $inventory));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('| 2026 ', str_replace('   |', ' |', $tester->getDisplay()));
        self::assertSame(Command::FAILURE, $tester->execute(['--format' => 'json']));
        self::assertStringContainsString('"secret": "2026"', $tester->getDisplay());
    }

    public function testASecretThatRotatesFasterThanItsKeysRetireIsWarnedAbout(): void
    {
        $inventory = new Inventory(
            new SecretDefinition('fast', RetirementPolicy::after(new DateInterval('P90D')), new DateInterval('P2D')),
            new SecretDefinition('slow', RetirementPolicy::after(new DateInterval('P90D')), new DateInterval('P30D')),
        );
        $tester = new CommandTester(new StatusCommand(new Rotator($inventory, new FaultyStore(), new MockClock()), $inventory));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringEndsWith("+\nfast: it rotates faster than its previous keys retire; its ring will fill and its rotations stop. Shorten retirement_window or lengthen max_age.\n", $tester->getDisplay());
    }

    public function testASecretKeptForeverSaysHowManyRotationsAreLeft(): void
    {
        $clock = new MockClock('2026-12-01 00:00:00');
        $inventory = new Inventory(
            new SecretDefinition('pseudonyms', RetirementPolicy::forever(), new DateInterval('P30D')),
            new SecretDefinition('on-demand', RetirementPolicy::forever()),
        );
        $rotator = new Rotator($inventory, new FaultyStore(), $clock);
        $tester = new CommandTester(new StatusCommand($rotator, $inventory));
        $warning = "+\npseudonyms: its previous keys never retire, so its ring fills; rotations left before they stop: %d. Lengthen max_age, or remove it to rotate on compromise only.\n";

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringEndsWith(\sprintf($warning, 23), $tester->getDisplay());

        $rotator->initialize('pseudonyms');
        $rotator->initialize('on-demand');

        $tester->execute([]);
        self::assertStringEndsWith(\sprintf($warning, 23), $tester->getDisplay());

        for ($left = 22; $left >= 0; --$left) {
            // The month passes and a key is staged, then the propagation delay passes and it signs.
            $clock->modify('+30 days');
            $rotator->advance('pseudonyms');
            $clock->modify('+1 day');
            $rotator->advance('pseudonyms');
            $tester->execute(['--format' => 'json']);
            self::assertSame([$left, null], $this->rotationsLeft($tester->getDisplay()));
        }

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringEndsWith("+\npseudonyms: its previous keys never retire and its ring is full: its rotations have stopped, and only a compromise replaces its key. Remove max_age.\n", $tester->getDisplay());

        // A compromise goes past the limit of the rotations.
        $rotator->compromise('pseudonyms');
        $tester->execute(['--format' => 'json']);
        self::assertSame([0, null], $this->rotationsLeft($tester->getDisplay()));
    }

    /**
     * @return array<mixed>
     */
    private function rotationsLeft(string $json): array
    {
        $status = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($status);
        self::assertIsArray($status['secrets']);

        return array_column($status['secrets'], 'rotations_left');
    }

    public function testASecretNotYetInitializedAsJson(): void
    {
        $rings = new Rings();
        $tester = new CommandTester(new StatusCommand($rings->rotator, $rings->inventory));

        self::assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));
        $status = json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($status);
        self::assertIsArray($status['secrets']);
        self::assertSame(['secret' => 'cookies', 'initialized' => false, 'version' => null, 'age_days' => null, 'due_at' => null, 'due' => false, 'overdue' => false, 'rotation' => null, 'keys' => 0, 'compromised_keys' => 0, 'rotations_left' => null], $status['secrets'][0]);
    }
}
