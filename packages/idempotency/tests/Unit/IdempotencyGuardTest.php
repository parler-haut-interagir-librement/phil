<?php

declare(strict_types=1);

namespace Phil\Idempotency\Tests\Unit;

use DateTimeImmutable;
use Phil\Idempotency\Exception\IdempotencyKeyReused;
use Phil\Idempotency\Exception\InvalidIdempotencyValue;
use Phil\Idempotency\Exception\RequestInProgress;
use Phil\Idempotency\Exception\ReservationLost;
use Phil\Idempotency\Exception\WriteNotConfirmed;
use Phil\Idempotency\IdempotencyDecision;
use Phil\Idempotency\IdempotencyGuard;
use Phil\Idempotency\IdempotencyKey;
use Phil\Idempotency\IdempotencyOutcome;
use Phil\Idempotency\IdempotencyRecord;
use Phil\Idempotency\IdempotencyReservation;
use Phil\Idempotency\IdempotencyScope;
use Phil\Idempotency\IdempotencyState;
use Phil\Idempotency\IdempotentRun;
use Phil\Idempotency\PayloadFingerprint;
use Phil\Idempotency\StoredResponse;
use Phil\Idempotency\Tests\Unit\Fixture\RecordingStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

#[CoversClass(IdempotencyGuard::class)]
#[CoversClass(IdempotentRun::class)]
#[CoversClass(IdempotencyKeyReused::class)]
#[CoversClass(RequestInProgress::class)]
#[CoversClass(InvalidIdempotencyValue::class)]
#[CoversClass(ReservationLost::class)]
#[CoversClass(WriteNotConfirmed::class)]
#[CoversClass(IdempotencyReservation::class)]
final class IdempotencyGuardTest extends TestCase
{
    private RecordingStore $store;

    private MockClock $clock;

    private IdempotencyScope $scope;

    private IdempotencyKey $key;

    protected function setUp(): void
    {
        $this->store = new RecordingStore();
        $this->clock = new MockClock(new DateTimeImmutable('2026-11-11 12:00:00 UTC'));
        $this->scope = IdempotencyScope::of('client:1');
        $this->key = IdempotencyKey::fromString('k-1');
    }

    public function testTheFirstRunReservesRunsAndKeepsItsAnswerForTheRetention(): void
    {
        $runs = 0;
        $run = $this->guard()->run($this->scope, $this->key, $this->fingerprint(), static function () use (&$runs): StoredResponse {
            ++$runs;

            return StoredResponse::of(201, [], 'made');
        });

        self::assertSame(1, $runs);
        self::assertFalse($run->replayed);
        self::assertSame('made', $run->response->body);
        self::assertSame(['find', 'reserve', 'complete'], $this->store->calls);
        self::assertSame('2026-11-11 12:05:00', $this->store->reservedUntil?->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-12 12:00:00', $this->store->keptUntil?->format('Y-m-d H:i:s'));
    }

    public function testARetryReplaysWithoutRunning(): void
    {
        $guard = $this->guard();
        $guard->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => StoredResponse::of(201, [], 'made'));

        $run = $guard->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => throw new RuntimeException('Ran twice.'));

        self::assertTrue($run->replayed);
        self::assertSame('made', $run->response->body);
        self::assertSame(201, $run->response->status);
    }

    public function testAnotherPayloadUnderTheSameKeyIsRefused(): void
    {
        $guard = $this->guard();
        $guard->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => StoredResponse::nothing());

        $this->expectException(IdempotencyKeyReused::class);
        $this->expectExceptionMessageIsOrContains('This idempotency key was used with another request.');

        $guard->run($this->scope, $this->key, PayloadFingerprint::ofParts('other'), static fn (): StoredResponse => StoredResponse::nothing());
    }

    public function testARunInProgressIsRetriedAfterTheSecondsLeftOnItsReservation(): void
    {
        $this->store->records['client:1|k-1'] = IdempotencyRecord::inProgress($this->fingerprint(), new DateTimeImmutable('2026-11-11 12:01:30 UTC'));

        try {
            $this->guard()->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => throw new RuntimeException('Ran beside the first.'));
            self::fail('A run in progress was not refused.');
        } catch (RequestInProgress $requestInProgress) {
            self::assertSame(90, $requestInProgress->retryAfter);
            self::assertSame('A request with this idempotency key is in progress.', $requestInProgress->getMessage());
        }
    }

    public function testAFailedRunIsMarkedFailedAndThrownAgainThenRunsAgain(): void
    {
        $guard = $this->guard();

        try {
            $guard->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => throw new RuntimeException('Down.'));
            self::fail('The failure was swallowed.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Down.', $runtimeException->getMessage());
        }

        self::assertSame(IdempotencyState::Failed, $this->store->records['client:1|k-1']->state);
        self::assertSame('2026-11-12 12:00:00', $this->store->keptUntil?->format('Y-m-d H:i:s'));

        $run = $guard->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => StoredResponse::of(200, [], 'second'));

        self::assertFalse($run->replayed);
        self::assertSame('second', $run->response->body);
    }

    public function testTheReservationIsTheShorterOfItsTtlAndTheRetention(): void
    {
        $this->guard()->begin($this->scope, $this->key, $this->fingerprint(), 60);

        self::assertSame('2026-11-11 12:01:00', $this->store->reservedUntil?->format('Y-m-d H:i:s'));
    }

    public function testARetentionOfTheCallReplacesTheGuards(): void
    {
        $this->guard()->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => StoredResponse::nothing(), 3600);

        self::assertSame('2026-11-11 13:00:00', $this->store->keptUntil?->format('Y-m-d H:i:s'));
    }

    public function testALostReservationIsDecidedAgainOnWhatTookIt(): void
    {
        $this->store->losses = 1;
        $this->store->stolenBy = IdempotencyRecord::completed($this->fingerprint(), StoredResponse::of(202, [], 'other run'), new DateTimeImmutable('2026-11-12 12:00:00 UTC'));

        $decision = $this->guard()->begin($this->scope, $this->key, $this->fingerprint());

        self::assertSame(IdempotencyOutcome::Replay, $decision->outcome);
        self::assertSame('other run', $decision->replay()?->body);
        self::assertNull($decision->reservation);
        self::assertSame(['find', 'reserve', 'find'], $this->store->calls);
    }

    public function testAKeyThatKeepsChangingHandsIsInProgressAfterThreeAttempts(): void
    {
        $this->store->losses = 5;

        $decision = $this->guard()->begin($this->scope, $this->key, $this->fingerprint());

        self::assertSame(IdempotencyOutcome::InProgress, $decision->outcome);
        self::assertNull($decision->reservation);
        self::assertSame(['find', 'reserve', 'find', 'reserve', 'find', 'reserve'], $this->store->calls);
        self::assertSame(300, $this->guard()->inProgress($decision)->retryAfter);
    }

    public function testAKeyReservedOnTheSecondAttemptProceeds(): void
    {
        $this->store->losses = 2;
        $decision = $this->guard()->begin($this->scope, $this->key, $this->fingerprint());

        self::assertSame(IdempotencyOutcome::Proceed, $decision->outcome);
        self::assertSame($this->store->tokens['client:1|k-1'], $decision->reservation?->token);
        self::assertCount(6, $this->store->calls);
    }

    public function testADecisionWithoutRecordWaitsTheWholeReservation(): void
    {
        $decision = IdempotencyDecision::for(null, $this->fingerprint());

        self::assertSame(300, $this->guard()->inProgress($decision)->retryAfter);
    }

    #[TestWith([0, 300])]
    #[TestWith([86_400, 0])]
    public function testTheTimesOfTheGuardAreAtLeastOneSecond(int $retention, int $reservation): void
    {
        $this->expectException(InvalidIdempotencyValue::class);

        new IdempotencyGuard($this->store, $this->clock, $retention, $reservation);
    }

    public function testTheRetentionOfACallIsAtLeastOneSecond(): void
    {
        $this->expectException(InvalidIdempotencyValue::class);
        $this->expectExceptionMessageIsOrContains('The retention of an idempotency key is at least 1 second; 0 is not.');

        $this->guard()->complete($this->reservation(), StoredResponse::nothing(), 0);
    }

    public function testFailingKeepsTheKeyForTheRetention(): void
    {
        $this->guard()->fail($this->reservation(), 120);

        self::assertSame('2026-11-11 12:02:00', $this->store->keptUntil?->format('Y-m-d H:i:s'));
    }

    public function testByDefaultAKeyIsReservedFiveMinutesAndKeptOneDay(): void
    {
        new IdempotencyGuard($this->store, $this->clock)->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => StoredResponse::nothing());

        self::assertSame(['2026-11-11 12:05:00', '2026-11-12 12:00:00'], [$this->store->reservedUntil?->format('Y-m-d H:i:s'), $this->store->keptUntil?->format('Y-m-d H:i:s')]);
    }

    public function testOneSecondIsEnough(): void
    {
        $guard = new IdempotencyGuard($this->store, $this->clock, 1, 1);
        $reservation = $guard->begin($this->scope, $this->key, $this->fingerprint())->reservation;
        self::assertInstanceOf(IdempotencyReservation::class, $reservation);
        $guard->complete($reservation, StoredResponse::nothing(), 1);

        self::assertSame(['2026-11-11 12:00:01', '2026-11-11 12:00:01'], [$this->store->reservedUntil?->format('Y-m-d H:i:s'), $this->store->keptUntil?->format('Y-m-d H:i:s')]);
    }

    public function testTheDecisionOfANewKeyHoldsItsReservation(): void
    {
        $decision = $this->guard()->begin($this->scope, $this->key, $this->fingerprint());

        self::assertSame(IdempotencyOutcome::Proceed, $decision->outcome);
        self::assertSame([$this->scope, $this->key, $this->store->tokens['client:1|k-1']], [$decision->reservation?->scope, $decision->reservation?->key, $decision->reservation?->token]);
    }

    public function testARunThatEndsAfterAnotherRunTookItsKeyIsTold(): void
    {
        $guard = $this->guard();

        try {
            $guard->run($this->scope, $this->key, $this->fingerprint(), function (): StoredResponse {
                $this->store->tokens['client:1|k-1'] = 'another-run';

                return StoredResponse::of(200, [], 'late');
            });
            self::fail('A lost reservation was not reported.');
        } catch (ReservationLost) {
        }

        self::assertSame(IdempotencyState::InProgress, $this->store->records['client:1|k-1']->state, 'The other run was overwritten.');
        self::assertSame(['find', 'reserve', 'complete'], $this->store->calls);
    }

    public function testAFailedRunWhoseKeyWasTakenThrowsItsOwnFailure(): void
    {
        try {
            $this->guard()->run($this->scope, $this->key, $this->fingerprint(), function (): StoredResponse {
                $this->store->tokens['client:1|k-1'] = 'another-run';

                throw new RuntimeException('Down.');
            });
            self::fail('The failure was swallowed.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Down.', $runtimeException->getMessage());
        }

        self::assertSame(IdempotencyState::InProgress, $this->store->records['client:1|k-1']->state, 'The other run was marked failed.');
        self::assertSame(['find', 'reserve', 'fail'], $this->store->calls);
    }

    #[TestWith([-5, 1])]
    #[TestWith([0, 1])]
    #[TestWith([1, 1])]
    #[TestWith([7, 7])]
    public function testARetryIsAtLeastOneSecondAway(int $seconds, int $retryAfter): void
    {
        self::assertSame($retryAfter, RequestInProgress::retryAfter($seconds)->retryAfter);
    }

    private function reservation(): IdempotencyReservation
    {
        $reservation = $this->guard()->begin($this->scope, $this->key, $this->fingerprint())->reservation;
        self::assertInstanceOf(IdempotencyReservation::class, $reservation);

        return $reservation;
    }

    private function guard(): IdempotencyGuard
    {
        return new IdempotencyGuard($this->store, $this->clock, 86_400, 300);
    }

    private function fingerprint(): PayloadFingerprint
    {
        return PayloadFingerprint::ofRequest('POST', '/api/things', '{"a":1}');
    }

    public function testAReservationTheStoreDidNotConfirmNeverRuns(): void
    {
        $this->store->unconfirmed = ['reserve'];

        try {
            $this->guard()->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => throw new RuntimeException('Ran without a reservation.'));
            self::fail('A reservation the store did not confirm was run.');
        } catch (WriteNotConfirmed $writeNotConfirmed) {
            self::assertSame('The store did not confirm the write of this idempotency key.', $writeNotConfirmed->getMessage());
        }

        self::assertSame(['find', 'reserve'], $this->store->calls);
    }

    /**
     * The operation ran: its caller gets its response, and the reservation still refuses a duplicate until it expires.
     */
    public function testAResponseTheStoreDidNotConfirmIsReturnedAndItsKeyStaysReserved(): void
    {
        $this->store->unconfirmed = ['complete'];
        $guard = $this->guard();

        $run = $guard->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => StoredResponse::of(201, [], 'made'));

        self::assertFalse($run->replayed);
        self::assertSame('made', $run->response->body);
        self::assertSame(IdempotencyState::InProgress, $this->store->find($this->scope, $this->key)?->state);

        $this->expectException(RequestInProgress::class);
        $guard->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => throw new RuntimeException('Ran twice.'));
    }

    public function testAFailedRunWhoseFailureTheStoreDidNotConfirmThrowsItsOwnFailure(): void
    {
        $this->store->unconfirmed = ['fail'];
        $failure = new RuntimeException('Card declined.');

        try {
            $this->guard()->run($this->scope, $this->key, $this->fingerprint(), static fn (): StoredResponse => throw $failure);
            self::fail('The failure of the run was not thrown.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        self::assertSame(IdempotencyState::InProgress, $this->store->find($this->scope, $this->key)?->state);
    }

    public function testAReservationLastsItsLengthWhenTheClocksGoBack(): void
    {
        $this->clock = new MockClock('2026-11-01 01:45:00', 'America/Toronto');
        new IdempotencyGuard($this->store, $this->clock, 3_600, 1_800)->begin($this->scope, $this->key, $this->fingerprint());

        self::assertSame($this->clock->now()->getTimestamp() + 1_800, $this->store->reservedUntil?->getTimestamp());
    }
}
