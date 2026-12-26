<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit;

use DateInterval;
use DateTimeImmutable;
use Phil\SecretsRotation\Advance;
use Phil\SecretsRotation\Compromise;
use Phil\SecretsRotation\Event\KeyCreated;
use Phil\SecretsRotation\Event\KeyPromoted;
use Phil\SecretsRotation\Event\KeyRetired;
use Phil\SecretsRotation\Event\KeyStaged;
use Phil\SecretsRotation\Event\SecretCompromised;
use Phil\SecretsRotation\Exception\ForeignFailure;
use Phil\SecretsRotation\Exception\InvalidKeyRing;
use Phil\SecretsRotation\Exception\InvalidStep;
use Phil\SecretsRotation\Exception\StaleKeyRing;
use Phil\SecretsRotation\Exception\UnknownSecret;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\KeyState;
use Phil\SecretsRotation\RetirementPolicy;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretDefinition;
use Phil\SecretsRotation\SecretStatus;
use Phil\SecretsRotation\Step;
use Phil\SecretsRotation\Store\InMemoryKeyRingStore;
use Phil\SecretsRotation\Tests\Fixtures\FaultyStore;
use Phil\SecretsRotation\Tests\Fixtures\FrozenClock;
use Phil\SecretsRotation\Tests\Fixtures\RecordingDispatcher;
use Phil\SecretsRotation\Tests\Fixtures\ScriptedRewrap;
use Phil\SecretsRotation\Tests\Fixtures\ScriptedTester;
use Phil\SecretsRotation\Tests\Fixtures\SequenceGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;

#[CoversClass(Rotator::class)]
#[CoversClass(Compromise::class)]
#[CoversClass(ForeignFailure::class)]
#[CoversClass(Advance::class)]
#[CoversClass(InvalidStep::class)]
#[CoversClass(UnknownSecret::class)]
#[CoversClass(KeyCreated::class)]
#[CoversClass(KeyStaged::class)]
#[CoversClass(KeyPromoted::class)]
#[CoversClass(KeyRetired::class)]
#[CoversClass(SecretCompromised::class)]
final class RotatorTest extends TestCase
{
    private FrozenClock $clock;

    private InMemoryKeyRingStore $store;

    private RecordingDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock();
        $this->store = new InMemoryKeyRingStore();
        $this->dispatcher = new RecordingDispatcher();
    }

    public function testInitializeGivesTheFirstKeyCurrentAtOnceAndOnlyOnce(): void
    {
        $rotator = $this->rotator($this->definition());

        $ring = $rotator->initialize('app');
        self::assertSame(1, $ring->revision);
        self::assertSame(1, $ring->current()->version);
        self::assertSame(SequenceGenerator::material(1), $ring->current()->material());
        self::assertEquals($this->clock->now(), $ring->current()->promotedAt);
        self::assertSame($ring, $this->store->load('app'));

        self::assertSame($ring, $rotator->initialize('app'));
        self::assertSame($ring, $rotator->ring('app'));
    }

    public function testARingIsReadOnlyForADeclaredSecret(): void
    {
        $this->expectException(UnknownSecret::class);
        $this->expectExceptionMessageIs('The inventory declares no secret "other".');

        $this->rotator($this->definition())->ring('other');
    }

    public function testARingIsReadOnceInitialized(): void
    {
        $this->expectException(UnknownSecret::class);
        $this->expectExceptionMessageIs('The store holds no key ring for secret "app" yet: initialize it first.');

        $this->rotator($this->definition())->ring('app');
    }

    public function testInitializeIsForADeclaredSecret(): void
    {
        $this->expectException(UnknownSecret::class);

        $this->rotator($this->definition())->initialize('other');
    }

    public function testTheFourStepsRotateTheSecret(): void
    {
        $tester = new ScriptedTester();
        $rotator = $this->rotator($this->definition(propagation: 'PT1H', testers: [$tester]));
        $rotator->initialize('app');

        $this->clock->advance('+1 minute');
        $created = $rotator->create('app');
        self::assertSame(2, $created->revision);
        self::assertSame(KeyState::Pending, $created->pending()?->state);
        self::assertSame(2, $created->pending()->version);
        self::assertSame(SequenceGenerator::material(2), $created->pending()->material());
        self::assertEquals($this->clock->now(), $created->pending()->createdAt);
        self::assertSame($created, $rotator->create('app'));

        $this->clock->advance('+1 minute');
        $staged = $rotator->stage('app');
        self::assertSame(3, $staged->revision);
        self::assertEquals($this->clock->now(), $staged->staged()?->stagedAt);
        self::assertSame($staged, $rotator->stage('app'));
        self::assertSame([SequenceGenerator::material(1), SequenceGenerator::material(2)], $staged->materials());

        $report = $rotator->test('app');
        self::assertTrue($report->passed());
        self::assertSame(2, $report->version);
        self::assertSame('app', $report->secret);
        self::assertSame([2], $tester->tested);

        $this->clock->advance('+1 hour');
        $promoted = $rotator->promote('app');
        self::assertSame(4, $promoted->revision);
        self::assertSame(2, $promoted->current()->version);
        self::assertEquals($this->clock->now(), $promoted->current()->promotedAt);
        self::assertSame(1, $promoted->previous()[0]->version);
        self::assertEquals($this->clock->now(), $promoted->previous()[0]->demotedAt);
        self::assertNull($promoted->inFlight());
        self::assertSame([2, 2], $tester->tested);
        self::assertSame($promoted, $rotator->promote('app'));

        $retired = $rotator->retire('app');
        self::assertSame(5, $retired->revision);
        self::assertSame([2], KeyRingTest::versions($retired->keys()));
        self::assertSame($retired, $rotator->retire('app'));

        $start = new DateTimeImmutable('2026-12-04T10:00:00+00:00');
        self::assertEquals([
            new KeyCreated('app', 2, $start->modify('+1 minute')),
            new KeyStaged('app', 2, $start->modify('+2 minutes')),
            new KeyPromoted('app', 2, 1, $start->modify('+62 minutes')),
            new KeyRetired('app', 1, $start->modify('+62 minutes')),
        ], $this->dispatcher->events);
    }

    public function testStagingWithoutRotationChangesNothing(): void
    {
        $rotator = $this->rotator($this->definition());
        $ring = $rotator->initialize('app');

        self::assertSame($ring, $rotator->stage('app'));
        self::assertSame($ring, $rotator->promote('app'));
        self::assertSame([], $this->dispatcher->events);
    }

    public function testTestingNeedsAStagedKey(): void
    {
        $rotator = $this->rotator($this->definition());
        $rotator->initialize('app');
        $rotator->create('app');

        $this->expectException(InvalidStep::class);
        $this->expectExceptionMessageIs('Secret "app": no key is staged.');

        $rotator->test('app');
    }

    public function testAPendingKeyIsNotPromoted(): void
    {
        $rotator = $this->rotator($this->definition());
        $rotator->initialize('app');
        $rotator->create('app');

        $this->expectException(InvalidStep::class);
        $this->expectExceptionMessageIs('Secret "app": key 2 is pending: stage it once it is placed.');

        $rotator->promote('app');
    }

    public function testAStagedKeyIsPromotedOnlyAfterItsPropagationDelay(): void
    {
        $rotator = $this->rotator($this->definition(propagation: 'PT1H'));
        $rotator->initialize('app');
        $rotator->create('app');
        $rotator->stage('app');

        $this->clock->advance('+59 minutes');

        try {
            $rotator->promote('app');
            self::fail('A key promoted before its propagation delay.');
        } catch (InvalidStep $invalidStep) {
            self::assertSame('Secret "app": key 2 reaches every instance at 2026-12-04T11:00:00+00:00.', $invalidStep->getMessage());
        }

        $this->clock->advance('+1 minute');
        self::assertSame(2, $rotator->promote('app')->current()->version);
    }

    public function testATesterHoldsThePromotionBack(): void
    {
        $tester = new ScriptedTester('the signed link was refused', 'uri-signer');
        $rotator = $this->rotator($this->definition(testers: [new ScriptedTester(), $tester]));
        $rotator->initialize('app');
        $rotator->create('app');
        $rotator->stage('app');

        self::assertFalse($rotator->test('app')->passed());

        try {
            $rotator->promote('app');
            self::fail('A refused key promoted.');
        } catch (InvalidStep $invalidStep) {
            self::assertSame('Secret "app": key 2 was refused: uri-signer: the signed link was refused.', $invalidStep->getMessage());
        }

        self::assertSame(1, $rotator->ring('app')->current()->version);
        $tester->refusal = null;
        self::assertSame(2, $rotator->promote('app')->current()->version);
    }

    public function testARotationLeavesTheLastPlacesToCompromises(): void
    {
        $rotator = $this->rotator($this->definition(retirement: RetirementPolicy::forever()));
        $this->fill($rotator);
        self::assertCount(24, $rotator->ring('app')->keys());

        try {
            $rotator->create('app');
            self::fail('A rotation took a place kept for a compromise.');
        } catch (InvalidStep $invalidStep) {
            self::assertSame('Secret "app": its ring holds 24 keys, and a rotation starts below 24: shorten its retirement policy, or lengthen its maximal age, so that previous keys retire.', $invalidStep->getMessage());
        }

        self::assertCount(25, $rotator->compromise('app')->keys());
        self::assertCount(26, $rotator->compromise('app', true)->keys());
    }

    public function testRetiringFollowsThePolicyWindow(): void
    {
        $rotator = $this->rotator($this->definition(retirement: RetirementPolicy::after(new DateInterval('P90D'))));
        $this->rotate($rotator);
        $this->clock->advance('+89 days');
        $ring = $rotator->retire('app');

        self::assertSame([2, 1], KeyRingTest::versions($ring->keys()));

        $this->clock->advance('+1 day');

        self::assertSame([2], KeyRingTest::versions($rotator->retire('app')->keys()));
    }

    public function testAForeverKeyIsNeverRetired(): void
    {
        $rotator = $this->rotator($this->definition(retirement: RetirementPolicy::forever()));
        $this->rotate($rotator);
        $this->clock->advance('+3650 days');

        self::assertSame([2, 1], KeyRingTest::versions($rotator->retire('app')->keys()));
    }

    public function testARewrappedKeyIsRetiredOnceNothingRemainsUnderIt(): void
    {
        $rewrap = new ScriptedRewrap();
        $rewrap->remaining[1] = 3;
        $rotator = $this->rotator($this->definition(retirement: RetirementPolicy::afterRewrap(new DateInterval('PT1H')), rewrap: $rewrap));
        $this->rotate($rotator);

        self::assertSame([2, 1], KeyRingTest::versions($rotator->retire('app')->keys()));
        self::assertSame([], $rewrap->asked);

        $this->clock->advance('+1 hour');
        self::assertSame([2, 1], KeyRingTest::versions($rotator->retire('app')->keys()));
        self::assertSame([['app', 1]], $rewrap->asked);

        $rewrap->remaining[1] = 0;
        self::assertSame([2], KeyRingTest::versions($rotator->retire('app')->keys()));
    }

    public function testACompromisedKeyIsNeverRetired(): void
    {
        $rotator = $this->rotator($this->definition());
        $rotator->initialize('app');
        $rotator->compromise('app');

        self::assertSame([2, 1], KeyRingTest::versions($rotator->retire('app')->keys()));
    }

    public function testCompromiseReplacesTheCurrentKeyWithANewOneAtOnce(): void
    {
        $rotator = $this->rotator($this->definition(propagation: 'P1D'));
        $rotator->initialize('app');
        $rotator->create('app');

        $this->clock->advance('+1 minute');

        $ring = $rotator->compromise('app');

        self::assertSame([3, 1], KeyRingTest::versions($ring->keys()));
        self::assertSame(SequenceGenerator::material(3), $ring->current()->material());
        self::assertEquals($this->clock->now(), $ring->current()->promotedAt);
        self::assertTrue($ring->get(1)?->isCompromised());
        self::assertEquals($this->clock->now(), $ring->get(1)->compromisedAt);
        self::assertSame([SequenceGenerator::material(3)], $ring->materials());
        self::assertEquals([new SecretCompromised('app', [1], 3, $this->clock->now())], \array_slice($this->dispatcher->events, 1));
    }

    public function testCompromisePromotesTheStagedKeyThatAlreadyVerifies(): void
    {
        $rotator = $this->rotator($this->definition(retirement: RetirementPolicy::forever(), propagation: 'P1D'));
        $rotator->initialize('app');
        $rotator->create('app');
        $rotator->stage('app');

        $this->clock->advance('+1 day');
        $rotator->promote('app');
        $rotator->create('app');
        $rotator->stage('app');

        $ring = $rotator->compromise('app');

        self::assertSame([3, 2, 1], KeyRingTest::versions($ring->keys()));
        self::assertSame(SequenceGenerator::material(3), $ring->current()->material());
        self::assertTrue($ring->get(2)?->isCompromised());
        self::assertFalse($ring->get(1)?->isCompromised());
        self::assertSame([3, 1], KeyRingTest::versions($ring->verifying()));
    }

    public function testCompromisingTheWholeRingTakesEveryKeyAsKnown(): void
    {
        $rotator = $this->rotator($this->definition(retirement: RetirementPolicy::forever()));
        $this->rotate($rotator);
        $rotator->compromise('app');
        $rotator->create('app');
        $rotator->stage('app');

        $ring = $rotator->compromise('app', true);

        self::assertSame([5, 3, 2, 1], KeyRingTest::versions($ring->keys()));
        self::assertSame([5], KeyRingTest::versions($ring->verifying()));
        self::assertSame([3, 2, 1], KeyRingTest::versions($ring->compromised()));
        self::assertEquals(new SecretCompromised('app', [3, 1], 5, $this->clock->now()), $this->dispatcher->events[\count($this->dispatcher->events) - 1]);
    }

    public function testCompromiseIsRefusedWhenTheRingWouldOverflow(): void
    {
        $rotator = $this->rotator($this->definition(retirement: RetirementPolicy::forever()));
        $this->fill($rotator);

        for ($keys = KeyRing::MAX_KEYS_BEFORE_ROTATION; $keys < KeyRing::MAX_KEYS; ++$keys) {
            $rotator->compromise('app');
        }

        self::assertCount(32, $rotator->ring('app')->keys());

        $this->expectException(InvalidStep::class);
        $this->expectExceptionMessageIs('Secret "app": its ring would hold more than 32 keys: shorten its retirement policy and retire its previous keys, or start it a new ring, then declare the compromise again.');

        $rotator->compromise('app');
    }

    public function testAFailureLeavesNoOtherSecretWithItsLeakedKeys(): void
    {
        $store = new FaultyStore();
        $rotator = $this->rotatorOn($store, 'first', 'broken', 'foreign', 'never', 'last');

        foreach (['first', 'broken', 'foreign', 'last'] as $secret) {
            $rotator->initialize($secret);
        }

        $store->failures = ['broken' => InvalidKeyRing::because('damaged'), 'foreign' => new RuntimeException('dsn with a password')];

        $compromises = $rotator->compromiseInventory();

        self::assertSame(['first', 'broken', 'foreign', 'last'], array_column($compromises, 'secret'));
        self::assertSame([true, false, false, true], array_map(static fn (Compromise $compromise): bool => $compromise->done(), $compromises));
        self::assertSame($store->failures['broken'], $compromises[1]->failure);
        self::assertInstanceOf(ForeignFailure::class, $compromises[2]->failure);
        self::assertMatchesRegularExpression('/^Secret "foreign": RuntimeException thrown at RotatorTest\.php:\d+\.$/D', $compromises[2]->failure->getMessage());
        self::assertSame(2, $store->load('last')?->current()->version);

        try {
            $rotator->compromiseAll();
            self::fail('The failure was not thrown.');
        } catch (InvalidKeyRing $invalidKeyRing) {
            self::assertSame($store->failures['broken'], $invalidKeyRing, 'the first failure');
            self::assertSame(3, $store->load('last')->current()->version, 'thrown once every secret was tried');
        }
    }

    public function testEachSecretNamedIsCompromisedOnce(): void
    {
        $rotator = $this->rotator($this->definition('app', RetirementPolicy::forever()), $this->definition('mailer'));
        $this->rotate($rotator);

        $compromises = $rotator->compromiseEach(['missing', 'app', 'app', 'mailer']);
        self::assertSame([0, 1, 2], array_keys($compromises));

        self::assertSame(['missing', 'app', 'mailer'], array_column($compromises, 'secret'));
        self::assertInstanceOf(UnknownSecret::class, $compromises[0]->failure);
        self::assertSame([2], KeyRingTest::versions($compromises[1]->ring?->compromised() ?? []), 'the current key alone');
        self::assertInstanceOf(UnknownSecret::class, $compromises[2]->failure);
        self::assertSame(['The inventory declares no secret "missing".', ''], [$compromises[0]->reason(), $compromises[1]->reason()]);
        self::assertSame([3, 2, 1], KeyRingTest::versions($rotator->compromiseEach(['app'], true)[0]->ring?->compromised() ?? []));
    }

    public function testACompromiseAnotherProcessMovedPastIsTriedOnceMore(): void
    {
        $store = new FaultyStore();
        $rotator = $this->rotatorOn($store, 'app');
        $rotator->initialize('app');

        $store->beforeSave = static fn (): KeyRing => $rotator->create('app');

        self::assertSame([1], KeyRingTest::versions($rotator->compromiseEach(['app'])[0]->ring?->compromised() ?? []));

        $store->beforeSave = static function () use ($rotator, $store): void {
            $rotator->compromise('app');
            $store->beforeSave = static fn (): KeyRing => $rotator->compromise('app');
        };
        $compromise = $rotator->compromiseEach(['app'], true)[0];
        self::assertInstanceOf(StaleKeyRing::class, $compromise->failure, 'once, not for ever');
    }

    public function testALeakedKeyReplacedMeanwhileIsNotTakenForTheNewOne(): void
    {
        $store = new FaultyStore();
        $rotator = $this->rotatorOn($store, 'app');
        $rotator->initialize('app');
        $rotator->create('app');
        $rotator->stage('app');

        $store->beforeSave = static fn (): KeyRing => $rotator->promote('app');

        $compromise = $rotator->compromiseEach(['app'])[0];

        self::assertFalse($compromise->done());
        self::assertInstanceOf(StaleKeyRing::class, $compromise->failure);
        self::assertSame([2, 1], KeyRingTest::versions($rotator->ring('app')->verifying()));

        $rotator->create('app');
        $rotator->stage('app');

        $store->beforeSave = static fn (): KeyRing => $rotator->promote('app');
        self::assertSame([3, 2, 1], KeyRingTest::versions($rotator->compromiseEach(['app'], true)[0]->ring?->compromised() ?? []), 'the whole ring reaches it');
    }

    public function testAListenerThatFailsDoesNotHideACompromiseThatIsDone(): void
    {
        $dispatcher = self::createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willThrowException(new RuntimeException('mailer down'));
        $rotator = new Rotator(new Inventory($this->definition()), $this->store, $this->clock, $dispatcher);
        $rotator->initialize('app');

        $compromise = $rotator->compromiseEach(['app'])[0];

        self::assertTrue($compromise->done());
        self::assertSame(2, $compromise->ring->current()->version);
        self::assertInstanceOf(ForeignFailure::class, $compromise->failure);
    }

    public function testAStoreHasRingsOnceASecretHasOneEvenDamaged(): void
    {
        $store = new FaultyStore();
        $rotator = $this->rotatorOn($store, 'app', 'mailer');
        self::assertFalse($rotator->hasRings());

        $store->failures = ['mailer' => InvalidKeyRing::because('damaged')];
        self::assertTrue($rotator->hasRings());

        $store->failures = [];
        $rotator->initialize('mailer');
        self::assertTrue($rotator->hasRings());
    }

    public function testCompromiseAllCompromisesEveryInitializedRing(): void
    {
        $rotator = $this->rotator($this->definition('app', RetirementPolicy::forever()), $this->definition('mailer'), $this->definition('later'));
        $this->rotate($rotator);
        $rotator->initialize('mailer');

        $rings = $rotator->compromiseAll();

        self::assertSame(['app', 'mailer'], array_keys($rings));
        self::assertSame([2, 1], KeyRingTest::versions($rings['app']->compromised()));
        self::assertSame([1], KeyRingTest::versions($rings['mailer']->compromised()));
        self::assertNull($this->store->load('later'));
    }

    public function testAdvanceInitializesThenWaitsForTheDueMoment(): void
    {
        $rotator = $this->rotator($this->definition(maxAge: 'P30D'));

        $advance = $rotator->advance('app');
        self::assertSame([Step::Initialized], $advance->steps);
        self::assertTrue($advance->took(Step::Initialized));
        self::assertFalse($advance->took(Step::Created));
        self::assertNull($advance->reason);
        self::assertSame('app', $advance->secret);
        self::assertSame(1, $advance->ring->revision);

        $this->clock->advance('+29 days');
        self::assertSame([], $rotator->advance('app')->steps);
    }

    public function testAdvanceRotatesASecretThatNeedsNoPlacementInOneGo(): void
    {
        $rotator = $this->rotator($this->definition(maxAge: 'P30D'));
        $rotator->initialize('app');

        $this->clock->advance('+30 days');

        $advance = $rotator->advance('app');

        self::assertSame([Step::Created, Step::Staged, Step::Promoted, Step::Retired], $advance->steps);
        self::assertSame([2], KeyRingTest::versions($advance->ring->keys()));
        self::assertSame($advance->ring, $this->store->load('app'));
        self::assertSame([], $rotator->advance('app')->steps);
    }

    public function testAdvanceWaitsForAPersonToPlaceAPendingKey(): void
    {
        $rotator = $this->rotator($this->definition(maxAge: 'P30D', placement: true));
        $rotator->initialize('app');

        $this->clock->advance('+30 days');

        $advance = $rotator->advance('app');
        self::assertSame([Step::Created, Step::Waiting], $advance->steps);
        self::assertSame('key 2 waits to be placed, then staged', $advance->reason);
        self::assertSame(2, $advance->ring->pending()?->version);

        $rotator->stage('app');
        self::assertSame([Step::Promoted, Step::Retired], $rotator->advance('app')->steps);
    }

    public function testAdvanceTellsEveryStepBeforeItWaitsOrIsRefused(): void
    {
        $rotator = $this->rotator($this->definition(retirement: RetirementPolicy::after(new DateInterval('P7D')), maxAge: 'P7D', placement: true));
        $this->rotate($rotator);
        $this->clock->advance('+7 days');

        self::assertSame([Step::Retired, Step::Created, Step::Waiting], $rotator->advance('app')->steps);

        $this->store = new InMemoryKeyRingStore();
        $rotator = $this->rotator($this->definition(maxAge: 'P7D', testers: [new ScriptedTester('down')]));
        $rotator->initialize('app');

        $this->clock->advance('+7 days');

        self::assertSame([Step::Created, Step::Staged, Step::Refused], $rotator->advance('app')->steps);
    }

    public function testAdvanceWaitsForThePropagationDelay(): void
    {
        $rotator = $this->rotator($this->definition(maxAge: 'P30D', propagation: 'PT1H'));
        $rotator->initialize('app');

        $this->clock->advance('+30 days');

        $advance = $rotator->advance('app');
        self::assertSame([Step::Created, Step::Staged, Step::Waiting], $advance->steps);
        self::assertSame('key 2 reaches every instance at 2027-01-03T11:00:00+00:00', $advance->reason);

        $this->clock->advance('+1 hour');
        self::assertSame([Step::Promoted, Step::Retired], $rotator->advance('app')->steps);
    }

    public function testAdvanceStopsOnARefusal(): void
    {
        $tester = new ScriptedTester('no answer');
        $rotator = $this->rotator($this->definition(testers: [$tester]));
        $rotator->initialize('app');
        $rotator->create('app');

        $advance = $rotator->advance('app');

        self::assertSame([Step::Staged, Step::Refused], $advance->steps);
        self::assertSame('scripted: no answer', $advance->reason);
        self::assertSame(1, $advance->ring->current()->version);
    }

    public function testAdvanceRetiresBeforeItRotates(): void
    {
        $rotator = $this->rotator($this->definition(retirement: RetirementPolicy::after(new DateInterval('P7D')), maxAge: 'P30D'));
        $this->rotate($rotator);
        $this->clock->advance('+7 days');

        self::assertSame([Step::Retired], $rotator->advance('app')->steps);
    }

    public function testAdvanceNeverRotatesASecretWithoutMaximalAge(): void
    {
        $rotator = $this->rotator($this->definition());
        $rotator->initialize('app');

        $this->clock->advance('+3650 days');

        self::assertSame([], $rotator->advance('app')->steps);
    }

    public function testTheStatusOfAnUninitializedSecret(): void
    {
        $status = $this->rotator($this->definition(impact: 'Signs every session out.'))->status('app');

        self::assertSame('app', $status->secret);
        self::assertSame('Signs every session out.', $status->impact);
        self::assertFalse($status->initialized);
        self::assertNull($status->currentVersion);
        self::assertSame(0, $status->keys);
    }

    public function testTheStatusTellsTheAgeAndWhenARotationIsDueThenOverdue(): void
    {
        $rotator = $this->rotator($this->definition(maxAge: 'P30D', propagation: 'P1D', impact: 'Links expire.'));
        $rotator->initialize('app');

        $this->clock->advance('+30 days -1 second');

        $status = $rotator->status('app');
        self::assertTrue($status->initialized);
        self::assertSame('Links expire.', $status->impact);
        self::assertSame(1, $status->currentVersion);
        self::assertEquals(new DateTimeImmutable('2026-12-04T10:00:00+00:00'), $status->currentSince);
        self::assertSame(30 * 86400 - 1, $status->ageInSeconds);
        self::assertEquals(new DateTimeImmutable('2027-01-03T10:00:00+00:00'), $status->dueAt);
        self::assertFalse($status->due);
        self::assertFalse($status->overdue);
        self::assertNull($status->inFlight);
        self::assertNull($status->inFlightSince);
        self::assertNull($status->nextRetirementAt);
        self::assertSame(0, $status->compromisedKeys);
        self::assertSame(1, $status->keys);

        $this->clock->advance('+1 second');
        self::assertTrue($rotator->status('app')->due);
        self::assertFalse($rotator->status('app')->overdue);

        $this->clock->advance('+8 days -1 second');
        self::assertFalse($rotator->status('app')->overdue);

        $this->clock->advance('+1 second');
        self::assertTrue($rotator->status('app')->overdue);
    }

    public function testTheStatusOfASecretWithoutMaximalAgeIsNeverDue(): void
    {
        $rotator = $this->rotator($this->definition());
        $rotator->initialize('app');

        $this->clock->advance('+3650 days');
        $status = $rotator->status('app');

        self::assertNull($status->dueAt);
        self::assertFalse($status->due);
        self::assertFalse($status->overdue);
    }

    public function testTheStatusTellsTheRotationInFlightTheNextRetirementAndTheCompromisedKeys(): void
    {
        $rotator = $this->rotator($this->definition(retirement: RetirementPolicy::after(new DateInterval('P90D'))));
        $this->rotate($rotator);
        $this->clock->advance('+1 day');
        $this->rotate($rotator);
        $this->clock->advance('+1 hour');
        $rotator->create('app');

        $status = $rotator->status('app');
        self::assertSame(KeyState::Pending, $status->inFlight);
        self::assertEquals($this->clock->now(), $status->inFlightSince);
        self::assertEquals(new DateTimeImmutable('2027-03-04T10:00:00+00:00'), $status->nextRetirementAt);
        self::assertSame(4, $status->keys);

        $this->clock->advance('+1 hour');
        $rotator->stage('app');
        self::assertSame(KeyState::Staged, $rotator->status('app')->inFlight);
        self::assertEquals($this->clock->now(), $rotator->status('app')->inFlightSince);

        $rotator->compromise('app');
        $status = $rotator->status('app');
        self::assertSame(1, $status->compromisedKeys);
        self::assertEquals(new DateTimeImmutable('2027-03-04T10:00:00+00:00'), $status->nextRetirementAt);
    }

    public function testTheNextRetirementIsTheEarliestOfThePreviousKeys(): void
    {
        $this->store->save(new KeyRing('app', 1, [
            KeyRingTest::current(4),
            KeyRingTest::current(3)->demoted(KeyTest::at('13:00')),
            KeyRingTest::current(2)->demoted(KeyTest::at('11:00')),
            KeyRingTest::current(1)->demoted(KeyTest::at('12:00')),
        ]));
        $rotator = $this->rotator($this->definition(retirement: RetirementPolicy::after(new DateInterval('PT1H'))));

        self::assertEquals(KeyTest::at('12:00'), $rotator->status('app')->nextRetirementAt);
    }

    public function testTheReportGivesEverySecretInOrder(): void
    {
        $rotator = $this->rotator($this->definition('mailer'), $this->definition('app'));
        $rotator->initialize('app');

        $report = $rotator->report();

        self::assertSame(['mailer', 'app'], array_map(static fn (SecretStatus $status): string => $status->secret, $report));
        self::assertFalse($report[0]->initialized);
        self::assertTrue($report[1]->initialized);
    }

    public function testAStepReadAtAnOldRevisionIsStale(): void
    {
        $rotator = $this->rotator($this->definition());
        $ring = $rotator->initialize('app');
        $rotator->create('app');

        $this->expectException(StaleKeyRing::class);

        $this->store->save($ring->with([$ring->current(), Key::pending(9, SequenceGenerator::material(9), $this->clock->now())]));
    }

    public function testRotatingWorksWithoutADispatcher(): void
    {
        $rotator = new Rotator(new Inventory($this->definition()), $this->store, $this->clock);
        $this->rotate($rotator);
        self::assertSame([2], KeyRingTest::versions($rotator->retire('app')->keys()));
        $rotator->compromise('app');

        self::assertSame(3, $rotator->ring('app')->current()->version);
    }

    private function rotate(Rotator $rotator): void
    {
        if (!$this->store->load('app') instanceof KeyRing) {
            $rotator->initialize('app');
        }

        $rotator->create('app');
        $rotator->stage('app');
        $rotator->promote('app');
    }

    /**
     * Rotates a secret kept forever until no rotation starts any more.
     */
    private function fill(Rotator $rotator): void
    {
        for ($keys = 1; $keys < KeyRing::MAX_KEYS_BEFORE_ROTATION; ++$keys) {
            $this->rotate($rotator);
        }
    }

    private function rotatorOn(FaultyStore $store, string ...$secrets): Rotator
    {
        return new Rotator(new Inventory(...array_map(fn (string $secret): SecretDefinition => $this->definition($secret, RetirementPolicy::forever()), array_values($secrets))), $store, $this->clock);
    }

    private function rotator(SecretDefinition ...$definitions): Rotator
    {
        return new Rotator(new Inventory(...$definitions), $this->store, $this->clock, $this->dispatcher);
    }

    /**
     * @param list<ScriptedTester> $testers
     */
    private function definition(
        string $name = 'app',
        ?RetirementPolicy $retirement = null,
        ?string $maxAge = null,
        string $propagation = 'PT0S',
        array $testers = [],
        bool $placement = false,
        ?ScriptedRewrap $rewrap = null,
        string $impact = '',
    ): SecretDefinition {
        return new SecretDefinition(
            $name,
            $retirement ?? RetirementPolicy::immediately(),
            null === $maxAge ? null : new DateInterval($maxAge),
            new DateInterval($propagation),
            new SequenceGenerator(),
            $impact,
            $placement,
            $testers,
            $rewrap,
        );
    }
}
