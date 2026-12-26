<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Application;

use Phil\SecretsRotation\Advance;
use Phil\SecretsRotation\Exception\ForeignFailure;
use Phil\SecretsRotation\Exception\UnknownSecret;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\Step;
use Phil\SecretsRotationBundle\Application\Exception\EmptyStore;
use Phil\SecretsRotationBundle\Application\SecretsAdvancer;
use Phil\SecretsRotationBundle\Tests\Fixtures\RecordingLogger;
use Phil\SecretsRotationBundle\Tests\Fixtures\Rings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use RuntimeException;

#[CoversClass(SecretsAdvancer::class)]
#[CoversClass(EmptyStore::class)]
final class SecretsAdvancerTest extends TestCase
{
    public function testTheMessageAdvancesTheWholeInventoryAndLogsNoMaterial(): void
    {
        $rings = new Rings();
        $logger = new RecordingLogger();

        $advancer = new SecretsAdvancer($rings->rotator, $rings->inventory, $logger);
        $advancer->advance(['cookies'], true);
        $advancer();

        self::assertNotNull($rings->store->load('cookies'));
        self::assertNotNull($rings->store->load('payments'));
        self::assertNotNull($rings->store->load('tested'));
        self::assertSame([
            [LogLevel::INFO, 'Secret "cookies" advanced: initialized; version 1 signs {"secret":"cookies","steps":"initialized","version":1,"reason":null}'],
            [LogLevel::INFO, 'Secret "payments" advanced: initialized; version 1 signs {"secret":"payments","steps":"initialized","version":1,"reason":null}'],
            [LogLevel::INFO, 'Secret "tested" advanced: initialized; version 1 signs {"secret":"tested","steps":"initialized","version":1,"reason":null}'],
        ], $logger->records);
        self::assertFalse($rings->leaks($logger->text()));
    }

    public function testADueRotationIsTakenAndNothingIsLoggedWhenNothingIsDue(): void
    {
        $rings = new Rings();
        $logger = new RecordingLogger();
        $advancer = new SecretsAdvancer($rings->rotator, $rings->inventory, $logger);
        $advancer->advance(['cookies'], true);

        $logger->records = [];

        $quiet = $advancer->advance(['cookies']);

        self::assertSame([], $logger->records);
        self::assertInstanceOf(Advance::class, $quiet['cookies']);
        self::assertSame([], $quiet['cookies']->steps);

        $rings->clock->modify('+31 days');
        $outcome = $advancer->advance(['cookies'])['cookies'];

        self::assertInstanceOf(Advance::class, $outcome);
        self::assertSame([Step::Created, Step::Staged, Step::Promoted], $outcome->steps);
        self::assertSame([[LogLevel::INFO, 'Secret "cookies" advanced: created, staged, promoted; version 2 signs {"secret":"cookies","steps":"created, staged, promoted","version":2,"reason":null}']], $logger->records);
        self::assertFalse($rings->leaks($logger->text()));
    }

    public function testAnEmptyStoreIsNotFilledWithoutBeingToldItIsNew(): void
    {
        $rings = new Rings();
        $logger = new RecordingLogger();
        $advancer = new SecretsAdvancer($rings->rotator, $rings->inventory, $logger);

        foreach ([[], ['cookies']] as $secrets) {
            try {
                $advancer->advance($secrets);
                self::fail('Lost keys were replaced without a word.');
            } catch (EmptyStore $emptyStore) {
                self::assertStringStartsWith('No secret has a key ring yet.', $emptyStore->getMessage());
            }
        }

        $advancer();

        self::assertCount(3, $logger->records, 'the message of the schedule is refused too, and logged');
        self::assertSame(LogLevel::ERROR, $logger->records[2][0]);
        self::assertFalse($rings->rotator->hasRings());
        self::assertSame([], new SecretsAdvancer(new Rotator(new Inventory(), $rings->store, $rings->clock), new Inventory(), $logger)->advance());

        $advancer->advance(['cookies'], true);
        self::assertSame(['cookies', 'payments', 'tested'], array_keys($advancer->advance()));
        self::assertNotNull($rings->store->load('payments'), 'a secret added to a store that has others is initialized');
    }

    public function testAnExceptionOfATesterStopsNoOtherSecretAndIsNotRepeated(): void
    {
        $rings = new Rings();
        $logger = new RecordingLogger();
        $rings->rotator->initialize('tested');
        $rings->rotator->create('tested');
        $rings->tester->failure = new RuntimeException('witness: https://user:password@provider.example');

        $outcomes = new SecretsAdvancer($rings->rotator, $rings->inventory, $logger)->advance(['tested', 'cookies']);

        self::assertInstanceOf(ForeignFailure::class, $outcomes['tested']);
        self::assertStringStartsWith('Secret "tested": RuntimeException thrown at ', $outcomes['tested']->getMessage());
        self::assertInstanceOf(Advance::class, $outcomes['cookies']);
        self::assertSame([LogLevel::ERROR, LogLevel::INFO], array_column($logger->records, 0));
        self::assertStringNotContainsString('witness', $logger->text());
    }

    public function testARefusalIsAWarningAndAFailureAnErrorThatStopsNoOtherSecret(): void
    {
        $rings = new Rings();
        $logger = new RecordingLogger();
        $rings->rotator->initialize('tested');
        $rings->rotator->create('tested');
        $rings->tester->refusal = 'the provider rejects it';

        $advancer = new SecretsAdvancer($rings->rotator, $rings->inventory, $logger);

        $outcomes = $advancer->advance(['missing', 'tested']);

        self::assertInstanceOf(UnknownSecret::class, $outcomes['missing']);
        self::assertInstanceOf(Advance::class, $outcomes['tested']);
        self::assertTrue($outcomes['tested']->took(Step::Refused));
        self::assertSame(LogLevel::ERROR, $logger->records[0][0]);
        self::assertSame('Secret "missing" could not advance: '.UnknownSecret::class.': The inventory declares no secret "missing". {"secret":"missing","exception_class":"Phil\\\\SecretsRotation\\\\Exception\\\\UnknownSecret","reason":"The inventory declares no secret \"missing\"."}', $logger->records[0][1]);
        self::assertSame(LogLevel::WARNING, $logger->records[1][0]);
        self::assertStringStartsWith('Secret "tested" was refused: scripted: the provider rejects it ', $logger->records[1][1]);
        self::assertCount(2, $logger->records);
        self::assertFalse($rings->leaks($logger->text()));
    }
}
