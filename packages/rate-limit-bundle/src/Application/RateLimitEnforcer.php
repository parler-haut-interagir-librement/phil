<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Application;

use DateInterval;
use Phil\RateLimitBundle\Application\Event\RateLimitExceeded;
use Phil\RateLimitBundle\Application\Event\RateLimitObserved;
use Phil\RateLimitBundle\Application\Event\RateLimitStoreFailed;
use Phil\RateLimitBundle\Application\Exception\RateLimitUnavailable;
use Phil\RateLimitBundle\Application\Exception\TooManyRequests;
use Phil\RateLimitBundle\Domain\Exception\UnknownLimiter;
use Phil\RateLimitBundle\Domain\ValueObject\Decision;
use Phil\RateLimitBundle\Domain\ValueObject\Rule;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Clock\Clock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\RateLimiter\Event\RateLimitExceededEvent;
use Symfony\Component\RateLimiter\RateLimit;

/**
 * Holds a request to its rules, in order: each consumes on its limiter for the key of its strategy, the first refusal
 * dispatches `RateLimitExceeded` and Symfony's `RateLimitExceededEvent` and throws `TooManyRequests`, and the tightest
 * of the accepted decisions is returned for the response's headers.
 *
 * A limiter in observation — its `observe` option — counts the same, but its refusal lets the request go on: it
 * dispatches `RateLimitObserved` and logs a warning naming the limiter, the route and the form, never the key, and its
 * decision is left out of the response's headers.
 *
 * A strategy that finds no key for the request — a `user` strategy without a signed-in user — leaves the rule out. A
 * form's submissions count under the key and the form's name, apart from the other requests of the same client. A
 * key longer than 200 bytes is replaced by its SHA-256.
 *
 * A refusal also counts against the request's key on the penalty limiter of the progressive ban, when it is enabled,
 * and is reported to the abuse channel.
 *
 * A limiter whose storage fails — a `RuntimeException` of its storage or its lock, Redis or the database unreachable —
 * refuses the request with `RateLimitUnavailable` or lets it through uncounted, as its `on_store_failure` says: by
 * default, a form's submission and a request of an unsafe method are refused, a read goes through; a limiter in
 * observation lets every request through. Either way, `RateLimitStoreFailed` is dispatched and an error logged, naming
 * the limiter, the route and the form. An HTTP exception a limiter throws is no failure of its storage: it is the answer
 * to a request it cannot count, and goes through as it is, unless the limiter is in observation.
 *
 * It keeps nothing between requests: the decision the headers are written from travels in a request attribute.
 */
final readonly class RateLimitEnforcer
{
    /** The longest key handed to a limiter as it is. */
    public const int MAX_KEY_LENGTH = 200;

    /** The request attribute that keeps the tightest accepted decision, which the response headers are written from. */
    public const string DECISION_ATTRIBUTE = '_phil_rate_limit';

    /** The kind of abuse a refusal reports. */
    public const string REFUSED = 'rate_limit.refused';

    /** The seconds a request refused for a failed storage is asked to wait: long enough for a restart, not for an outage. */
    public const int STORE_FAILURE_RETRY_AFTER = 60;

    public function __construct(
        private Limiters $limiters,
        private KeyResolvers $keys,
        private RateLimitHeaders $headers,
        private ?EventDispatcherInterface $events = null,
        private ?LoggerInterface $logger = null,
        private ?ClockInterface $clock = null,
        private ?Banishment $banishment = null,
        private ?AbuseReporter $abuse = null,
    ) {
    }

    /**
     * @param iterable<Rule> $rules
     * @param string|null    $form  the name of the form whose submission is limited
     *
     * @return Decision|null the accepted decision with the least left, null when no rule counted the request
     *
     * @throws TooManyRequests      when a limiter refuses the request
     * @throws RateLimitUnavailable when the storage of a limiter fails and the limiter refuses what it cannot count
     * @throws UnknownLimiter       when a rule names a limiter or a strategy nothing declares
     */
    public function enforce(Request $request, iterable $rules, ?string $form = null): ?Decision
    {
        $tightest = null;

        foreach ($rules as $rule) {
            $amount = $rule->amount ?? $this->limiters->amountOf($rule->limiter);
            $key = $this->keyOf($request, $rule->limiter, $rule->key);

            if (null === $key) {
                continue;
            }

            $decision = $this->consume($request, $rule->limiter, null === $form ? $key : $key.'|form:'.$form, $amount, $form);

            if ($decision->accepted && $decision->isTighterThan($tightest)) {
                $tightest = $decision;
            }
        }

        return $tightest;
    }

    /**
     * The key a request counts under for a strategy: the strategy named, or the limiter's own.
     *
     * @return string|null null when the strategy finds no key for the request
     *
     * @throws UnknownLimiter when the limiter or the strategy is not declared
     */
    public function keyOf(Request $request, string $limiter, ?string $strategy = null): ?string
    {
        return $this->keys->get($strategy ?? $this->limiters->keyOf($limiter))->keyOf($request);
    }

    /**
     * Consumes `$amount` on one limiter for a key already hashed.
     *
     * @return Decision the decision of the limiter: accepted, or refused by a limiter in observation, which lets the
     *                  request go on
     *
     * @throws TooManyRequests      when the limiter refuses the request
     * @throws RateLimitUnavailable when its storage fails and it refuses what it cannot count
     * @throws UnknownLimiter       when no limiter has that name
     */
    public function consume(Request $request, string $limiter, string $key, int $amount, ?string $form = null): Decision
    {
        $key = self::bounded($key);
        $counting = $this->limiters->get($limiter);
        $route = $request->attributes->get('_route');
        $route = \is_string($route) ? $route : null;

        try {
            $decision = $counting->consume($key, $amount, $request)->named($limiter);
        } catch (RuntimeException $runtimeException) {
            // An HTTP exception is a RuntimeException too, but the limiter's answer to the request, not a failure.
            if ($runtimeException instanceof HttpExceptionInterface && !$this->limiters->observes($limiter)) {
                throw $runtimeException;
            }

            return $this->storeFailed($request, $limiter, $route, $form, $runtimeException);
        }

        if ($decision->accepted) {
            return $decision;
        }

        if ($this->limiters->observes($limiter)) {
            $this->observed($limiter, $key, $decision, $route, $form);

            return $decision;
        }

        $this->banishment?->penalize($request);
        $this->events?->dispatch(new RateLimitExceeded($limiter, $key, $decision, $route, $form));
        $this->events?->dispatch(new RateLimitExceededEvent($this->rateLimitOf($decision), $limiter, $key));
        $this->abuse?->report(self::REFUSED, $request, ['limiter' => $limiter, 'form' => $form]);

        throw new TooManyRequests($decision, $this->headers->of($decision));
    }

    /**
     * Keeps an accepted decision on the request when it leaves less than the one kept so far, for the headers of the
     * response.
     */
    public function remember(Request $request, Decision $decision): void
    {
        $kept = $request->attributes->get(self::DECISION_ATTRIBUTE);

        if ($decision->accepted && $decision->isTighterThan($kept instanceof Decision ? $kept : null)) {
            $request->attributes->set(self::DECISION_ATTRIBUTE, $decision);
        }
    }

    /**
     * A decision as the `RateLimit` of `symfony/rate-limiter`: its moments counted from now, a limiter without a limit
     * as one of `PHP_INT_MAX`, as Symfony's own `no_limit` gives.
     *
     * @param bool|null $accepted whether the request goes on; the decision's own answer when null
     */
    public function rateLimitOf(Decision $decision, ?bool $accepted = null): RateLimit
    {
        $now = ($this->clock ?? Clock::get())->now();

        return new RateLimit(
            $decision->remaining,
            $now->add(new DateInterval('PT'.$decision->retryAfter.'S')),
            $accepted ?? $decision->accepted,
            $decision->limit ?? \PHP_INT_MAX,
            $now->add(new DateInterval('PT'.$decision->resetAfter.'S')),
        );
    }

    /**
     * @return array<string, string>
     */
    public function headersOf(Decision $decision): array
    {
        return $this->headers->of($decision);
    }

    /**
     * @throws RateLimitUnavailable when the limiter refuses what it cannot count
     */
    private function storeFailed(Request $request, string $limiter, ?string $route, ?string $form, RuntimeException $failure): Decision
    {
        $denied = !$this->limiters->observes($limiter) && $this->limiters->storeFailureOf($limiter)->denies($request->isMethodSafe(), null !== $form);
        $this->events?->dispatch(new RateLimitStoreFailed($limiter, $denied, $route, $form));
        $this->logger?->error('The storage of the rate limit "{limiter}" failed: the request was {outcome}.', [
            'limiter' => $limiter,
            'outcome' => $denied ? 'refused' : 'let through uncounted',
            'route' => $route,
            'form' => $form,
            'exception' => $failure,
        ]);

        if (!$denied) {
            // No limit: the response carries no rate-limit header, and the decision is never the tightest.
            return Decision::accepted(null, 0, 0)->named($limiter);
        }

        throw new RateLimitUnavailable($limiter, self::STORE_FAILURE_RETRY_AFTER, $failure);
    }

    private function observed(string $limiter, string $key, Decision $decision, ?string $route, ?string $form): void
    {
        $this->events?->dispatch(new RateLimitObserved($limiter, $key, $decision, $route, $form));
        $this->logger?->warning('The rate limit "{limiter}" in observation would have refused a request.', [
            'limiter' => $limiter,
            'route' => $route,
            'form' => $form,
            'limit' => $decision->limit,
            'retry_after' => $decision->retryAfter,
        ]);
    }

    /**
     * The key as a limiter receives it: its SHA-256 when it is longer than `MAX_KEY_LENGTH`.
     */
    public static function bounded(string $key): string
    {
        return \strlen($key) > self::MAX_KEY_LENGTH ? 'sha256:'.hash('sha256', $key) : $key;
    }
}
