<?php

declare(strict_types=1);

namespace Phil\ApiContractBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeImmutable;
use LogicException;
use Phil\ApiContract\Exception\InvalidContractValue;
use Phil\ApiContractBundle\Infrastructure\Http\AnonymousCallers;
use Phil\ApiContractBundle\Infrastructure\Http\ApiPlatformRequests;
use Phil\ApiContractBundle\Infrastructure\Http\CallerScopeResolver;
use Phil\ApiContractBundle\Infrastructure\Http\IdempotencyListener;
use Phil\ApiContractBundle\Infrastructure\Http\IdempotencyReservation;
use Phil\ApiContractBundle\Infrastructure\Http\Idempotent;
use Phil\ApiContractBundle\Infrastructure\Http\ProblemException;
use Phil\ApiContractBundle\Tests\Unit\Infrastructure\Fixture\AccountOrders;
use Phil\Idempotency\Exception\InvalidIdempotencyValue;
use Phil\Idempotency\Exception\RequestInProgress;
use Phil\Idempotency\Exception\ReservationLost;
use Phil\Idempotency\Exception\WriteNotConfirmed;
use Phil\Idempotency\IdempotencyKey;
use Phil\Idempotency\IdempotencyRecord;
use Phil\Idempotency\IdempotencyReservation as Reservation;
use Phil\Idempotency\IdempotencyScope;
use Phil\Idempotency\IdempotencyState;
use Phil\Idempotency\PayloadFingerprint;
use Phil\Idempotency\StoredResponse;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use RuntimeException;
use stdClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(IdempotencyListener::class)]
#[CoversClass(Idempotent::class)]
#[CoversClass(ProblemException::class)]
#[CoversClass(IdempotencyReservation::class)]
#[CoversClass(ApiPlatformRequests::class)]
final class IdempotencyListenerTest extends TestCase
{
    public function testANewKeyIsReservedThenAnswered(): void
    {
        $store = new InMemoryIdempotencyStore();
        $listener = self::listener($store);
        $request = self::request('k1');
        $event = self::controller($request, new Idempotent());

        $listener->onControllerArguments($event);
        self::assertSame(['reserve ip:10.0.0.1|k1'], $store->calls);
        self::assertSame('2026-11-03T12:01:40+00:00', $store->expiresAt?->format('c'));

        $response = new Response('{"id":1}', Response::HTTP_CREATED, ['Location' => '/orders/1', 'Content-Type' => 'application/json', 'X-Trace' => 'abc']);
        $listener->onResponse($this->response($request, $response));
        $record = $store->find(IdempotencyScope::of('ip:10.0.0.1'), IdempotencyKey::fromString('k1'));
        self::assertSame([201, ['Location' => ['/orders/1'], 'Content-Type' => ['application/json']], '{"id":1}'], [$record?->response?->status, $record?->response?->headers, $record?->response?->body]);
        self::assertFalse($request->attributes->has('_phil_api_contract_idempotency'));
        self::assertSame('2026-11-03T12:01:40+00:00', $store->completedUntil?->format('c'));

        $listener->onResponse($this->response($request, $response));
        self::assertCount(2, $store->calls());
    }

    public function testAReservationExpiresSoonAndItsAnswerIsKeptForTheRetention(): void
    {
        $store = new InMemoryIdempotencyStore();
        $listener = self::listener($store, reservationTtl: 30);
        $request = self::request('k1');

        $listener->onControllerArguments(self::controller($request, new Idempotent()));
        self::assertSame('2026-11-03T12:00:30+00:00', $store->expiresAt?->format('c'), 'A process that dies now blocks the key for 30 seconds, not for its retention.');

        $listener->onResponse($this->response($request, new Response('{}', Response::HTTP_CREATED)));
        self::assertSame('2026-11-03T12:01:40+00:00', $store->completedUntil?->format('c'));
    }

    public function testTheAttributeChangesTheLifetime(): void
    {
        $store = new InMemoryIdempotencyStore();
        $listener = self::listener($store);
        $request = self::request('k1');
        $listener->onControllerArguments(self::controller($request, new Idempotent(ttl: 5)));
        self::assertSame('2026-11-03T12:00:05+00:00', $store->expiresAt?->format('c'), 'A retention shorter than the reservation bounds it too.');

        $listener->onResponse($this->response($request, new Response('{}')));
        self::assertSame('2026-11-03T12:00:05+00:00', $store->completedUntil?->format('c'));

        $long = new InMemoryIdempotencyStore();
        $listener = self::listener($long);
        $request = self::request('k2');
        $listener->onControllerArguments(self::controller($request, new Idempotent(ttl: 7 * 86_400)));
        $listener->onResponse($this->response($request, new Response('{}')));
        self::assertSame(['2026-11-03T12:05:00+00:00', '2026-11-10T12:00:00+00:00'], [$long->expiresAt?->format('c'), $long->completedUntil?->format('c')]);
    }

    public function testAnAttributeTtlBelowOneSecondIsRefused(): void
    {
        foreach ([0, -1] as $ttl) {
            try {
                new Idempotent(ttl: $ttl);
                self::fail(\sprintf('A ttl of %d was accepted.', $ttl));
            } catch (InvalidContractValue $invalidContractValue) {
                self::assertSame(\sprintf('The ttl of #[Idempotent] is at least 1 second; %d is not.', $ttl), $invalidContractValue->getMessage());
            }
        }

        self::assertSame(1, new Idempotent(ttl: 1)->ttl);
    }

    public function testTheAttributeNamesThePolicyForAnonymousCallers(): void
    {
        self::assertNull(new Idempotent()->anonymous);
        self::assertSame(AnonymousCallers::ByIp, new Idempotent(anonymous: 'ip')->anonymous);
        self::assertSame(AnonymousCallers::Refuse, new Idempotent(anonymous: 'refuse')->anonymous);
        self::assertSame(AnonymousCallers::ByIp, new Idempotent(anonymous: AnonymousCallers::ByIp)->anonymous);

        foreach (['shared', 'IP', ''] as $policy) {
            try {
                new Idempotent(anonymous: $policy);
                self::fail(\sprintf('The policy "%s" was accepted.', $policy));
            } catch (InvalidContractValue $invalidContractValue) {
                self::assertSame(\sprintf('The anonymous of #[Idempotent] is "refuse" or "ip"; "%s" is not.', $policy), $invalidContractValue->getMessage());
            }
        }
    }

    public function testTheEndpointsPolicyIsGivenToTheScopeResolver(): void
    {
        $anonymous = self::request('k1');
        $anonymous->server->set('REMOTE_ADDR', '192.0.2.7');

        $store = new InMemoryIdempotencyStore();
        $listener = new IdempotencyListener($store, new CallerScopeResolver(), 100, new MockClock('2026-11-03 12:00:00 UTC'));

        $listener->onControllerArguments(self::controller($anonymous, new Idempotent(anonymous: 'ip')));
        self::assertSame(AnonymousCallers::ByIp, $anonymous->attributes->get(IdempotencyListener::ANONYMOUS_CALLERS));
        self::assertSame(['caller:'.PayloadFingerprint::ofParts('ip', '192.0.2.7')->hex.'|k1'], array_keys($store->records), 'The address is in the scope as its hash only.');
        self::assertStringNotContainsString('192.0.2.7', implode('', array_keys($store->records)));

        $refused = self::request('k2');
        $listener = new IdempotencyListener(new InMemoryIdempotencyStore(), new CallerScopeResolver(anonymous: AnonymousCallers::ByIp), 100, new MockClock('2026-11-03 12:00:00 UTC'));
        $this->assertProblem(403, CallerScopeResolver::ANONYMOUS, static fn () => $listener->onControllerArguments(self::controller($refused, new Idempotent(anonymous: AnonymousCallers::Refuse))));

        $unset = self::request('k3');
        new IdempotencyListener(new InMemoryIdempotencyStore(), new CallerScopeResolver(anonymous: AnonymousCallers::ByIp), 100, new MockClock('2026-11-03 12:00:00 UTC'))->onControllerArguments(self::controller($unset, new Idempotent()));
        self::assertFalse($unset->attributes->has(IdempotencyListener::ANONYMOUS_CALLERS), 'Without a policy of its own, the endpoint follows the option.');
    }

    public function testAKnownKeyIsReplayed(): void
    {
        $store = new InMemoryIdempotencyStore();
        $request = self::request('k1');
        $store->records['ip:10.0.0.1|k1'] = IdempotencyRecord::completed($this->fingerprint(), StoredResponse::of(201, ['Location' => ['/orders/1']], '{"id":1}'), new DateTimeImmutable('2026-11-04 UTC'));
        $cache = new Cache(maxage: 60);
        $event = self::controller($request, new Idempotent(), $cache);

        self::listener($store)->onControllerArguments($event);
        $response = ($event->getController())(...$event->getArguments());
        self::assertSame([], $event->getArguments(), 'The replay takes no argument of the original.');
        self::assertSame([$cache], $event->getAttributes(Cache::class), 'The replay keeps the attributes of the original, for the listeners of the response.');
        self::assertCount(1, $event->getAttributes(Idempotent::class));

        self::assertInstanceOf(Response::class, $response);
        self::assertSame([201, '{"id":1}', '/orders/1', 'true'], [$response->getStatusCode(), $response->getContent(), $response->headers->get('Location'), $response->headers->get(IdempotencyListener::REPLAYED_HEADER)]);
        self::assertSame([], $store->calls);
        self::assertFalse($request->attributes->has('_phil_api_contract_idempotency'), 'A replay holds no reservation for the response to complete.');
        self::assertSame('Idempotent-Replayed', IdempotencyListener::REPLAYED_HEADER);
    }

    public function testReusedKeysAndRequestsInProgress(): void
    {
        $store = new InMemoryIdempotencyStore();
        $request = self::request('k1');
        $store->records['ip:10.0.0.1|k1'] = IdempotencyRecord::inProgress(PayloadFingerprint::ofRequest('POST', '/other', ''), new DateTimeImmutable('2026-11-03 12:04:00 UTC'));
        $this->assertProblem(422, 'This Idempotency-Key was used with another request.', static fn () => self::listener($store)->onControllerArguments(self::controller($request, new Idempotent())));

        $store->records['ip:10.0.0.1|k1'] = IdempotencyRecord::completed(PayloadFingerprint::ofRequest('POST', '/orders', '{"item":"b"}'), StoredResponse::of(201, [], '{"id":1}'), new DateTimeImmutable('2026-11-04 UTC'));
        $this->assertProblem(422, 'This Idempotency-Key was used with another request.', static fn () => self::listener($store)->onControllerArguments(self::controller($request, new Idempotent())));

        $store->records['ip:10.0.0.1|k1'] = IdempotencyRecord::failed(PayloadFingerprint::ofRequest('PUT', '/orders', ''), new DateTimeImmutable('2026-11-04 UTC'));
        $this->assertProblem(422, 'This Idempotency-Key was used with another request.', static fn () => self::listener($store)->onControllerArguments(self::controller($request, new Idempotent())));

        $store->records['ip:10.0.0.1|k1'] = IdempotencyRecord::inProgress($this->fingerprint(), new DateTimeImmutable('2026-11-03 12:00:42 UTC'));

        try {
            self::listener($store)->onControllerArguments(self::controller($request, new Idempotent()));
            self::fail('A request in progress was let through.');
        } catch (ProblemException $problemException) {
            self::assertSame([409, 'A request with this Idempotency-Key is in progress.'], [$problemException->problem->status, $problemException->problem->title]);
            self::assertSame(['Retry-After' => '42'], $problemException->headers, 'The client retries once the reservation has expired.');
            self::assertInstanceOf(RequestInProgress::class, $problemException->getPrevious());
        }

        $racing = new InMemoryIdempotencyStore();
        $racing->reserves = false;
        $this->assertProblem(409, 'A request with this Idempotency-Key is in progress.', static fn () => self::listener($racing)->onControllerArguments(self::controller(self::request('k2'), new Idempotent())));
        self::assertFalse(self::request('k2')->attributes->has('_phil_api_contract_idempotency'));
    }

    public function testAFailedRequestRunsAgainWithTheSamePayload(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->records['ip:10.0.0.1|k1'] = IdempotencyRecord::failed($this->fingerprint(), new DateTimeImmutable('2026-11-04 UTC'));
        $request = self::request('k1');

        self::listener($store)->onControllerArguments(self::controller($request, new Idempotent()));

        self::assertSame(['reserve ip:10.0.0.1|k1'], $store->calls);
        self::assertInstanceOf(IdempotencyReservation::class, $request->attributes->get(IdempotencyListener::RESERVED));
    }

    public function testAMissingOrBadKeyIsABadRequest(): void
    {
        $store = new InMemoryIdempotencyStore();
        $this->assertProblem(400, 'An Idempotency-Key header is required.', static fn () => self::listener($store)->onControllerArguments(self::controller(self::request(null), new Idempotent())));

        try {
            self::listener($store)->onControllerArguments(self::controller(self::request("bad\x01"), new Idempotent()));
            self::fail('A bad key was read.');
        } catch (ProblemException $problemException) {
            self::assertSame([400, 'The Idempotency-Key header cannot be read.'], [$problemException->problem->status, $problemException->problem->title]);
            self::assertSame(IdempotencyListener::KEY_FORMAT, $problemException->problem->detail);
            self::assertSame('An idempotency key is 1 to 255 printable ASCII characters, without quotes, backslashes or surrounding spaces.', IdempotencyListener::KEY_FORMAT);
            self::assertInstanceOf(InvalidIdempotencyValue::class, $problemException->getPrevious(), 'The exception stays the previous one, for the log, never the detail.');
        }
    }

    public function testABodyPastTheCeilingIsTooLargeAndReservesNothing(): void
    {
        $store = new InMemoryIdempotencyStore();
        $listener = new IdempotencyListener($store, new FixedScopeResolver(), 100, new NativeClock(), maxBodyBytes: 11);

        try {
            $listener->onControllerArguments(self::controller(self::request('k1'), new Idempotent()));
            self::fail('A body past the ceiling was fingerprinted.');
        } catch (ProblemException $problemException) {
            self::assertSame([413, IdempotencyListener::BODY_TOO_LARGE, 'The body is 11 bytes at most.'], [$problemException->problem->status, $problemException->problem->title, $problemException->problem->detail]);
            self::assertSame('The request body is too large to be checked against its Idempotency-Key.', IdempotencyListener::BODY_TOO_LARGE);
            self::assertInstanceOf(RequestBodyTooLarge::class, $problemException->getPrevious());
        }

        $atTheCeiling = new IdempotencyListener($store, new FixedScopeResolver(), 100, new NativeClock(), maxBodyBytes: 12);
        $request = self::request('k1');
        $atTheCeiling->onControllerArguments(self::controller($request, new Idempotent()));
        self::assertInstanceOf(IdempotencyReservation::class, $request->attributes->get(IdempotencyListener::RESERVED));
    }

    public function testABodyWithoutLengthIsReadToOneBytePastTheCeilingAndNoFurther(): void
    {
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, str_repeat('x', 4096));
        rewind($stream);
        $request = Request::create('/orders', 'POST', content: $stream);
        $request->headers->remove('Content-Length');
        $request->headers->set('Idempotency-Key', 'k1');

        $this->assertProblem(413, IdempotencyListener::BODY_TOO_LARGE, static fn () => new IdempotencyListener(new InMemoryIdempotencyStore(), new FixedScopeResolver(), 100, new NativeClock(), maxBodyBytes: 100)->onControllerArguments(self::controller($request, new Idempotent())));
        self::assertSame(101, ftell($stream));
    }

    public function testAFailureOrAStreamIsForgotten(): void
    {
        foreach ([new Response('', Response::HTTP_INTERNAL_SERVER_ERROR), new Response('', Response::HTTP_SERVICE_UNAVAILABLE), new StreamedResponse(static function (): void {})] as $response) {
            $store = new InMemoryIdempotencyStore();
            $listener = self::listener($store);
            $request = self::request('k1');
            $listener->onControllerArguments(self::controller($request, new Idempotent()));
            $listener->onResponse($this->response($request, $response));

            self::assertSame(['reserve ip:10.0.0.1|k1', 'fail ip:10.0.0.1|k1'], $store->calls);
            self::assertSame(IdempotencyState::Failed, $store->records['ip:10.0.0.1|k1']->state);
            self::assertSame('2026-11-03T12:01:40+00:00', $store->completedUntil?->format('c'));
        }

        $store = new InMemoryIdempotencyStore();
        $listener = self::listener($store);
        $request = self::request('k1');
        $listener->onControllerArguments(self::controller($request, new Idempotent()));
        $listener->onResponse($this->response($request, new Response('', 499)));
        self::assertSame('complete ip:10.0.0.1|k1', $store->calls[1]);
    }

    public function testAControllerWithoutTheAttributeIsLeftAlone(): void
    {
        $store = new InMemoryIdempotencyStore();
        $request = self::request(null);
        self::listener($store)->onControllerArguments(self::controller($request, null));
        self::listener($store)->onResponse($this->response($request, new Response()));
        self::assertSame([], $store->calls);
        self::assertSame('_phil_api_contract_idempotency', IdempotencyListener::RESERVED);

        $request->attributes->set(IdempotencyListener::RESERVED, new IdempotencyReservation(Reservation::create(IdempotencyScope::of('ip:10.0.0.1'), IdempotencyKey::fromString('k1')), 100));
        new IdempotencyListener(null, new FixedScopeResolver(), 100, new NativeClock())->onResponse($this->response($request, new Response()));
        self::assertTrue($request->attributes->has(IdempotencyListener::RESERVED));
    }

    public function testARequestApiPlatformHandlesIsLeftAloneEvenWithTheAttribute(): void
    {
        foreach (['_api_resource_class' => 'App\Entity\Book', '_api_operation' => new stdClass()] as $name => $value) {
            $store = new InMemoryIdempotencyStore();
            $request = self::request(null);
            $request->attributes->set($name, $value);
            $event = self::controller($request, new Idempotent());
            $controller = $event->getController();

            self::listener($store)->onControllerArguments($event);
            self::listener($store)->onResponse($this->response($request, new Response()));
            self::assertSame([[], $controller, ['order-1']], [$store->calls, $event->getController(), $event->getArguments()], $name);
            self::assertFalse($request->attributes->has(IdempotencyListener::RESERVED));
            self::assertFalse($request->attributes->has(IdempotencyListener::ANONYMOUS_CALLERS));
        }

        $store = new InMemoryIdempotencyStore();
        $this->assertProblem(400, 'An Idempotency-Key header is required.', static fn () => self::listener($store)->onControllerArguments(self::controller(self::request(null), new Idempotent())));

        $withoutStore = self::request(null);
        $withoutStore->attributes->set('_api_operation', new stdClass());
        new IdempotencyListener(null, new FixedScopeResolver(), 100, new NativeClock())->onControllerArguments(self::controller($withoutStore, new Idempotent()));
        self::assertSame([], $store->calls);
    }

    public function testTheRequestKeepsTheReservationTheStoreGave(): void
    {
        $store = new InMemoryIdempotencyStore();
        $request = self::request('k1');
        self::listener($store)->onControllerArguments(self::controller($request, new Idempotent(ttl: 60)));

        $reserved = $request->attributes->get(IdempotencyListener::RESERVED);
        self::assertInstanceOf(IdempotencyReservation::class, $reserved);
        self::assertSame([$store->tokens['ip:10.0.0.1|k1'], 60], [$reserved->reservation->token, $reserved->ttl]);
    }

    /**
     * The controller outlived its reservation and another request reserved the key: its answer is not kept, and the
     * client is told so with a `409`, while the other request keeps the key.
     */
    public function testAnAnswerAfterAnotherRequestTookTheKeyIsAConflict(): void
    {
        $store = new InMemoryIdempotencyStore();
        $listener = self::listener($store);
        $request = self::request('k1');
        $listener->onControllerArguments(self::controller($request, new Idempotent()));
        $store->tokens['ip:10.0.0.1|k1'] = 'another request';

        try {
            $listener->onResponse($this->response($request, new Response('{"id":1}', Response::HTTP_CREATED)));
            self::fail('A lost reservation was not reported.');
        } catch (ProblemException $problemException) {
            self::assertSame([409, 'Another request with this Idempotency-Key took over: this response was not kept.'], [$problemException->problem->status, $problemException->problem->title]);
            self::assertSame(IdempotencyListener::RESERVATION_LOST, $problemException->problem->title);
            self::assertInstanceOf(ReservationLost::class, $problemException->getPrevious());
        }

        self::assertSame(IdempotencyState::InProgress, $store->records['ip:10.0.0.1|k1']->state, 'The other request was overwritten.');
        self::assertFalse($request->attributes->has(IdempotencyListener::RESERVED));
    }

    public function testAFailureAfterAnotherRequestTookTheKeyKeepsItsOwnResponse(): void
    {
        $store = new InMemoryIdempotencyStore();
        $listener = self::listener($store);
        $request = self::request('k1');
        $listener->onControllerArguments(self::controller($request, new Idempotent()));
        $store->tokens['ip:10.0.0.1|k1'] = 'another request';
        $event = $this->response($request, new Response('', Response::HTTP_BAD_GATEWAY));

        $listener->onResponse($event);

        self::assertSame(502, $event->getResponse()->getStatusCode());
        self::assertSame(['reserve ip:10.0.0.1|k1', 'fail ip:10.0.0.1|k1'], $store->calls);
        self::assertSame(IdempotencyState::InProgress, $store->records['ip:10.0.0.1|k1']->state);
    }

    public function testTheDefaultHeadersAreReplayed(): void
    {
        $store = new InMemoryIdempotencyStore();
        $listener = new IdempotencyListener($store, new FixedScopeResolver(), 100, new NativeClock());
        $request = self::request('k1');
        $listener->onControllerArguments(self::controller($request, new Idempotent()));
        $listener->onResponse($this->response($request, new Response('', Response::HTTP_CREATED, ['Location' => '/o/1', 'Content-Type' => 'text/plain', 'X-Trace' => 'a'])));

        self::assertSame(['Content-Type' => ['text/plain'], 'Location' => ['/o/1']], $store->records['ip:10.0.0.1|k1']->response?->headers);
    }

    public function testAReservationLastsFiveMinutesByDefault(): void
    {
        $store = new InMemoryIdempotencyStore();
        $clock = new readonly class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-11-03 12:00:00 UTC');
            }
        };
        new IdempotencyListener($store, new FixedScopeResolver(), 3_600, $clock)->onControllerArguments(self::controller(self::request('k1'), new Idempotent()));

        self::assertSame('2026-11-03T12:05:00+00:00', $store->expiresAt?->format('c'));
    }

    public function testWithoutAStoreTheAttributeCannotWork(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('An #[Idempotent] controller needs an IdempotencyStore');

        new IdempotencyListener(null, new FixedScopeResolver(), 100, new NativeClock())->onControllerArguments(self::controller(self::request('k1'), new Idempotent()));
    }

    public function testWithoutAClockItIsNow(): void
    {
        $store = new InMemoryIdempotencyStore();
        new IdempotencyListener($store, new FixedScopeResolver(), 100, new NativeClock())->onControllerArguments(self::controller(self::request('k1'), new Idempotent()));

        self::assertEqualsWithDelta(time() + 100, $store->expiresAt?->getTimestamp(), 5);
    }

    public function testANewKeyLeavesTheControllerAndItsArguments(): void
    {
        $event = self::controller(self::request('k1'), new Idempotent());
        $controller = $event->getController();

        self::listener(new InMemoryIdempotencyStore())->onControllerArguments($event);

        self::assertSame($controller, $event->getController());
        self::assertSame(['order-1'], $event->getArguments());
    }

    /**
     * A replay never runs the action: the check the action would make on its resource is the `access` method, run
     * with the arguments it names on every request, before the key is read.
     */
    public function testTheAccessMethodRunsBeforeEveryReplayWithTheArgumentsItNames(): void
    {
        $store = new InMemoryIdempotencyStore();
        $listener = self::listener($store);
        $orders = new AccountOrders();
        $request = self::request('k1');
        $listener->onControllerArguments(self::action($request, $orders, 'create', new Idempotent(access: 'mayOrderFor')));
        $listener->onResponse($this->response($request, new Response('acme:2', Response::HTTP_CREATED)));

        $replay = self::action(self::request('k1'), $orders, 'create', new Idempotent(access: 'mayOrderFor'));
        $listener->onControllerArguments($replay);
        self::assertSame('acme:2', self::answer($replay)->getContent());
        self::assertSame([['account' => 'acme'], ['account' => 'acme']], $orders->checks);

        $orders->granted = [];
        $this->assertProblem(403, IdempotencyListener::ACCESS_DENIED, static fn () => $listener->onControllerArguments(self::action(self::request('k1'), $orders, 'create', new Idempotent(access: 'mayOrderFor'))));
        self::assertSame('Access to this resource is denied.', IdempotencyListener::ACCESS_DENIED);

        $this->assertProblem(403, IdempotencyListener::ACCESS_DENIED, static fn () => $listener->onControllerArguments(self::action(self::request('k2'), $orders, 'create', new Idempotent(access: 'mayOrderFor'))));
        self::assertSame(['reserve ip:10.0.0.1|k1', 'complete ip:10.0.0.1|k1'], $store->calls, 'A refused request reserved its key.');
    }

    public function testAnAccessMethodThatReturnsNothingOrThrowsDecidesByItsException(): void
    {
        $store = new InMemoryIdempotencyStore();
        $orders = new AccountOrders();

        self::listener($store)->onControllerArguments(self::action(self::request('k1'), $orders, 'create', new Idempotent(access: 'noOpinion')));
        self::assertSame([['quantity' => 2, 'account' => 'acme']], $orders->checks);

        try {
            self::listener($store)->onControllerArguments(self::action(self::request('k2'), $orders, 'create', new Idempotent(access: 'denyUnlessAdmin')));
            self::fail('The exception of the access method was lost.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Admins only.', $runtimeException->getMessage());
        }

        self::assertSame(['reserve ip:10.0.0.1|k1'], $store->calls);
    }

    public function testTheAccessMethodIsAPublicMethodOfTheController(): void
    {
        $listener = self::listener(new InMemoryIdempotencyStore());

        foreach (['missing' => 'Phil\\ApiContractBundle\\Tests\\Unit\\Infrastructure\\Fixture\\AccountOrders has no public method "missing"', 'hidden' => 'AccountOrders has no public method "hidden"'] as $method => $message) {
            try {
                $listener->onControllerArguments(self::action(self::request('k1'), new AccountOrders(), 'create', new Idempotent(access: $method)));
                self::fail(\sprintf('The method "%s" was called.', $method));
            } catch (LogicException $logicException) {
                self::assertStringContainsString($message, $logicException->getMessage());
            }
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The access of #[Idempotent] names a public method of the controller; Closure has no public method "bindTo".');
        $listener->onControllerArguments(self::controller(self::request('k1'), new Idempotent(access: 'bindTo')));
    }

    public function testTheAccessOfTheAttributeIsAMethodName(): void
    {
        self::assertNull(new Idempotent()->access);
        self::assertSame('mayOrderFor', new Idempotent(access: 'mayOrderFor')->access);
        self::assertSame('_check2', new Idempotent(access: '_check2')->access);

        foreach (['', '2check', 'may order', 'Order::check', "check\n"] as $access) {
            try {
                new Idempotent(access: $access);
                self::fail(\sprintf('The access "%s" was accepted.', $access));
            } catch (InvalidContractValue $invalidContractValue) {
                self::assertSame(\sprintf('The access of #[Idempotent] is the name of a method of the controller; "%s" is not.', $access), $invalidContractValue->getMessage());
            }
        }
    }

    public function testAReservationTheStoreDidNotConfirmIsUnavailableAndRunsNothing(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->unconfirmed = ['reserve'];

        $request = self::request('k1');

        try {
            self::listener($store)->onControllerArguments(self::controller($request, new Idempotent()));
            self::fail('A reservation the store did not confirm was taken.');
        } catch (ProblemException $problemException) {
            self::assertSame([503, 'The Idempotency-Key could not be reserved: try again later.'], [$problemException->problem->status, $problemException->problem->title]);
            self::assertSame(IdempotencyListener::STORE_UNAVAILABLE, $problemException->problem->title);
            self::assertInstanceOf(WriteNotConfirmed::class, $problemException->getPrevious());
        }

        self::assertFalse($request->attributes->has(IdempotencyListener::RESERVED));
    }

    /**
     * The controller ran: its answer reaches the client, who has no reason to retry, and the reservation still
     * refuses a duplicate until it expires.
     */
    public function testAnAnswerTheStoreDidNotConfirmIsSentAsItIsAndTheKeyStaysReserved(): void
    {
        foreach ([[Response::HTTP_CREATED, 'complete'], [Response::HTTP_BAD_GATEWAY, 'fail']] as [$status, $write]) {
            $store = new InMemoryIdempotencyStore();
            $listener = self::listener($store);
            $request = self::request('k1');
            $listener->onControllerArguments(self::controller($request, new Idempotent()));
            $store->unconfirmed = [$write];
            $event = $this->response($request, new Response('{"id":1}', $status));

            $listener->onResponse($event);

            self::assertSame([$status, '{"id":1}'], [$event->getResponse()->getStatusCode(), $event->getResponse()->getContent()]);
            self::assertSame(['reserve ip:10.0.0.1|k1', $write.' ip:10.0.0.1|k1'], $store->calls);
            self::assertSame(IdempotencyState::InProgress, $store->records['ip:10.0.0.1|k1']->state);
            $this->assertProblem(409, 'A request with this Idempotency-Key is in progress.', static fn () => $listener->onControllerArguments(self::controller(self::request('k1'), new Idempotent())));
        }
    }

    public function testItRunsAfterTheListenersOfTheControllerAttributes(): void
    {
        self::assertSame(-10_100, IdempotencyListener::PRIORITY);
    }

    private function assertProblem(int $status, string $title, Closure $call): void
    {
        try {
            $call();
            self::fail($title);
        } catch (ProblemException $problemException) {
            self::assertSame([$status, $title, $status, $title], [$problemException->problem->status, $problemException->problem->title, $problemException->getCode(), $problemException->getMessage()]);
        }
    }

    private static function listener(InMemoryIdempotencyStore $store, int $reservationTtl = 300): IdempotencyListener
    {
        $clock = new readonly class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-11-03 12:00:00 UTC');
            }
        };

        return new IdempotencyListener($store, new FixedScopeResolver(), 100, $clock, ['Location', 'Content-Type'], $reservationTtl);
    }

    private static function request(?string $key): Request
    {
        $request = Request::create('/orders?x=1', 'POST', server: ['REMOTE_ADDR' => '10.0.0.1'], content: '{"item":"a"}');

        if (null !== $key) {
            $request->headers->set('Idempotency-Key', $key);
        }

        return $request;
    }

    private function fingerprint(): PayloadFingerprint
    {
        return PayloadFingerprint::ofRequest('POST', '/orders?x=1', '{"item":"a"}');
    }

    private static function controller(Request $request, ?Idempotent $attribute, object ...$others): ControllerArgumentsEvent
    {
        $kernel = self::createStub(HttpKernelInterface::class);
        $event = new ControllerEvent($kernel, static fn (string $id): Response => new Response($id), $request, HttpKernelInterface::MAIN_REQUEST);
        $event->setController($event->getController(), array_values($attribute instanceof Idempotent ? [$attribute, ...$others] : $others));

        return new ControllerArgumentsEvent($kernel, $event, ['order-1'], $request, HttpKernelInterface::MAIN_REQUEST);
    }

    /**
     * The `create` action of a controller object, with the arguments `$account` and `$quantity` resolved.
     */
    private static function action(Request $request, object $controller, string $method, Idempotent $attribute): ControllerArgumentsEvent
    {
        $kernel = self::createStub(HttpKernelInterface::class);
        $action = [$controller, $method];
        self::assertIsCallable($action);
        $event = new ControllerEvent($kernel, $action, $request, HttpKernelInterface::MAIN_REQUEST);
        $event->setController($event->getController(), [$attribute]);

        return new ControllerArgumentsEvent($kernel, $event, ['acme', 2], $request, HttpKernelInterface::MAIN_REQUEST);
    }

    private static function answer(ControllerArgumentsEvent $event): Response
    {
        $response = ($event->getController())(...$event->getArguments());
        self::assertInstanceOf(Response::class, $response);

        return $response;
    }

    private function response(Request $request, Response $response): ResponseEvent
    {
        return new ResponseEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response);
    }
}
