<?php

declare(strict_types=1);

namespace Phil\ApiContractBundle\Infrastructure\Http;

use Closure;
use LogicException;
use Phil\ApiContract\Problem\ProblemDetails;
use Phil\Idempotency\Contract\IdempotencyStore;
use Phil\Idempotency\Exception\InvalidIdempotencyValue;
use Phil\Idempotency\Exception\MissingIdempotencyKey;
use Phil\Idempotency\Exception\ReservationLost;
use Phil\Idempotency\Exception\WriteNotConfirmed;
use Phil\Idempotency\IdempotencyGuard;
use Phil\Idempotency\IdempotencyKey;
use Phil\Idempotency\IdempotencyOutcome;
use Phil\Idempotency\IdempotencyReservation as Reservation;
use Phil\Idempotency\PayloadFingerprint;
use Phil\Idempotency\StoredResponse;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;
use Psr\Clock\ClockInterface;
use ReflectionMethod;
use ReflectionParameter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Runs the idempotency guard of `phil/idempotency` around a controller marked `#[Idempotent]`, once its arguments are
 * resolved and the listeners of its attributes have run: `#[IsGranted]`, `#[IsCsrfTokenValid]`, `#[IsSignatureValid]`
 * and the value resolvers of its arguments decide on every request, a replay included, before any key is read. A
 * caller who lost access since the first request is refused, never answered with the stored response. A check the
 * action makes in its body is skipped by a replay: `#[Idempotent(access: …)]` names the method that makes it instead,
 * run here with the arguments it names.
 *
 * No key is a `400`; a key used with another request a `422`, as the IETF draft of the header answers; a key whose
 * first request is still running a `409` with `Retry-After`, the seconds left on its reservation; a key already
 * answered gets its response again, marked `Idempotent-Replayed: true`, by a controller that takes the original's
 * place and keeps its attributes, so that the listeners of the response — `#[Cache]` — still read them. Every refusal
 * is an RFC 9457 problem. A new key is reserved before the controller, and its response kept after it — or the key
 * marked failed, when the response is a `5xx` or cannot be kept, so that the client may retry.
 *
 * A controller that outlived its reservation, after which another request reserved the key, never overwrites that
 * request's outcome: its answer is replaced by a `409` problem, since the key now answers for the other request, and a
 * `5xx` of its own is left as it is.
 *
 * A store that does not confirm the reservation is a `503` problem, and the controller does not run. One that does
 * not confirm the response leaves it as it is: the key stays reserved until its reservation expires, while an error
 * would have the client retry a request that already ran.
 *
 * The body is fingerprinted once read to `$maxBodyBytes` and no further: a longer one is a `413` problem, before a byte
 * is read when its `Content-Length` says so, and no key is reserved.
 *
 * The reservation expires after `$reservationTtl` seconds (or the key's own retention, if shorter): a process that
 * dies before its response blocks retries for that long only. The answered key is then kept for its retention, `$ttl`
 * or the controller's `#[Idempotent(ttl: …)]`.
 *
 * A request API Platform handles is left alone, attribute or not: its operations are not guarded here.
 */
final readonly class IdempotencyListener
{
    public const string REPLAYED_HEADER = 'Idempotent-Replayed';

    public const string RESERVED = '_phil_api_contract_idempotency';

    /**
     * The request attribute that holds the endpoint's `#[Idempotent(anonymous: …)]`, set before the scope is resolved
     * and only when the endpoint gives one: a scope resolver reads it in place of the configured policy.
     */
    public const string ANONYMOUS_CALLERS = '_phil_api_contract_idempotency_anonymous';

    /**
     * The priority on `kernel.controller_arguments`: after Symfony's dispatcher of controller attributes, at -10000,
     * which runs the access checks the attributes declare.
     */
    public const int PRIORITY = -10_100;

    /** The largest body fingerprinted by default: the default ceiling of phil/safe-http, `Limits::$maxBytes`. */
    public const int MAX_BODY_BYTES = 1_048_576;

    /** The title of the `413` of a body past the ceiling. */
    public const string BODY_TOO_LARGE = 'The request body is too large to be checked against its Idempotency-Key.';

    /** The title of the `409` of a request that ended after another request took its key. */
    public const string RESERVATION_LOST = 'Another request with this Idempotency-Key took over: this response was not kept.';

    /** The title of the `503` of a key the store did not confirm reserving. */
    public const string STORE_UNAVAILABLE = 'The Idempotency-Key could not be reserved: try again later.';

    /** The title of the `403` of an `access` method that returned false. */
    public const string ACCESS_DENIED = 'Access to this resource is denied.';

    /** The `detail` of an unreadable key: fixed, never the exception's message. */
    public const string KEY_FORMAT = 'An idempotency key is 1 to 255 printable ASCII characters, without quotes, backslashes or surrounding spaces.';

    private ?IdempotencyGuard $guard;

    /**
     * @param list<string> $replayedHeaders the response headers kept and replayed
     */
    public function __construct(
        ?IdempotencyStore $store,
        private IdempotencyScopeResolver $scopes,
        private int $ttl,
        ClockInterface $clock,
        private array $replayedHeaders = ['Content-Type', 'Location'],
        int $reservationTtl = 300,
        private int $maxBodyBytes = self::MAX_BODY_BYTES,
    ) {
        $this->guard = $store instanceof IdempotencyStore ? new IdempotencyGuard($store, $clock, $ttl, $reservationTtl) : null;
    }

    public function onControllerArguments(ControllerArgumentsEvent $event): void
    {
        $request = $event->getRequest();

        if (ApiPlatformRequests::handles($request)) {
            return;
        }

        $attributes = $event->getAttributes(Idempotent::class);

        if ([] === $attributes) {
            return;
        }

        if (!$this->guard instanceof IdempotencyGuard) {
            throw new LogicException('An #[Idempotent] controller needs an IdempotencyStore: set phil_api_contract.idempotency.connection or cache_pool, or alias the port to a store of the application.');
        }

        $this->checkAccess($event, $attributes[0]);

        try {
            $key = IdempotencyKey::fromHeader($request->headers->get(IdempotencyKey::HEADER));
        } catch (MissingIdempotencyKey $missingIdempotencyKey) {
            throw ProblemException::of(Response::HTTP_BAD_REQUEST, 'An Idempotency-Key header is required.', previous: $missingIdempotencyKey);
        } catch (InvalidIdempotencyValue $invalidIdempotencyValue) {
            throw ProblemException::of(Response::HTTP_BAD_REQUEST, 'The Idempotency-Key header cannot be read.', self::KEY_FORMAT, $invalidIdempotencyValue);
        }

        if ($attributes[0]->anonymous instanceof AnonymousCallers) {
            $request->attributes->set(self::ANONYMOUS_CALLERS, $attributes[0]->anonymous);
        }

        try {
            $body = RequestBody::read($request, $this->maxBodyBytes);
        } catch (RequestBodyTooLarge $requestBodyTooLarge) {
            throw ProblemException::of(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, self::BODY_TOO_LARGE, \sprintf('The body is %d bytes at most.', $this->maxBodyBytes), $requestBodyTooLarge);
        }

        $scope = $this->scopes->scope($request);
        $ttl = $attributes[0]->ttl ?? $this->ttl;
        $fingerprint = PayloadFingerprint::ofRequest($request->getMethod(), $request->getRequestUri(), $body);

        try {
            $decision = $this->guard->begin($scope, $key, $fingerprint, $ttl);
        } catch (WriteNotConfirmed $writeNotConfirmed) {
            throw ProblemException::of(Response::HTTP_SERVICE_UNAVAILABLE, self::STORE_UNAVAILABLE, previous: $writeNotConfirmed);
        }

        if (IdempotencyOutcome::Reused === $decision->outcome) {
            throw ProblemException::of(Response::HTTP_UNPROCESSABLE_ENTITY, 'This Idempotency-Key was used with another request.');
        }

        if (IdempotencyOutcome::InProgress === $decision->outcome) {
            $inProgress = $this->guard->inProgress($decision);

            throw new ProblemException(ProblemDetails::create(Response::HTTP_CONFLICT, title: 'A request with this Idempotency-Key is in progress.'), ['Retry-After' => (string) $inProgress->retryAfter], $inProgress);
        }

        if (IdempotencyOutcome::Replay === $decision->outcome) {
            $replay = $decision->replay();
            $event->setController(static fn (): Response => self::replay($replay), $event->getAttributes('*'));
            $event->setArguments([]);
        } elseif ($decision->reservation instanceof Reservation) {
            // A new key, or a failed one run again: the reservation waits on the request for its response.
            $request->attributes->set(self::RESERVED, new IdempotencyReservation($decision->reservation, $ttl));
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        $reserved = $event->getRequest()->attributes->get(self::RESERVED);

        if (!$reserved instanceof IdempotencyReservation || !$this->guard instanceof IdempotencyGuard) {
            return;
        }

        $event->getRequest()->attributes->remove(self::RESERVED);

        $response = $event->getResponse();
        $content = $response->getContent();

        if (false === $content || $response->getStatusCode() >= Response::HTTP_INTERNAL_SERVER_ERROR) {
            try {
                $this->guard->fail($reserved->reservation, $reserved->ttl);
            } catch (ReservationLost|WriteNotConfirmed) {
                // The response is already a failure; the key stays with the request that holds it.
            }

            return;
        }

        $headers = [];

        foreach ($this->replayedHeaders as $name) {
            $value = $response->headers->get($name);

            if (null !== $value) {
                $headers[$name] = [$value];
            }
        }

        try {
            $this->guard->complete($reserved->reservation, StoredResponse::of($response->getStatusCode(), $headers, $content), $reserved->ttl);
        } catch (ReservationLost $reservationLost) {
            throw ProblemException::of(Response::HTTP_CONFLICT, self::RESERVATION_LOST, previous: $reservationLost);
        } catch (WriteNotConfirmed) {
            // The controller ran: its reservation still holds off a duplicate, an error would invite the retry.
        }
    }

    /**
     * Calls the controller's `access` method with the arguments of the action it names, before any key is read.
     */
    private function checkAccess(ControllerArgumentsEvent $event, Idempotent $idempotent): void
    {
        if (null === $idempotent->access) {
            return;
        }

        $controller = $event->getController();
        $target = \is_array($controller) ? $controller[0] : $controller;

        // A closure is an object too, whose methods are the Closure class's, never the application's.
        $check = \is_object($target) && !$target instanceof Closure && method_exists($target, $idempotent->access) ? new ReflectionMethod($target, $idempotent->access) : null;

        if (!$check instanceof ReflectionMethod || !$check->isPublic()) {
            throw new LogicException(\sprintf('The access of #[Idempotent] names a public method of the controller; %s has no public method "%s".', get_debug_type($target), $idempotent->access));
        }

        $arguments = array_intersect_key($event->getNamedArguments(), array_flip(array_map(static fn (ReflectionParameter $parameter): string => $parameter->name, $check->getParameters())));

        if (false === $check->invokeArgs($target, $arguments)) {
            throw ProblemException::of(Response::HTTP_FORBIDDEN, self::ACCESS_DENIED);
        }
    }

    private static function replay(?StoredResponse $stored): Response
    {
        $stored ??= StoredResponse::nothing();

        return new Response($stored->body, $stored->status, [...$stored->headers, self::REPLAYED_HEADER => 'true']);
    }
}
