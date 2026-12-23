<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Application;

use Phil\RateLimitBundle\Application\Contract\BanList;
use Phil\RateLimitBundle\Application\Event\KeyBanned;
use Phil\RateLimitBundle\Application\Event\RateLimitStoreFailed;
use Phil\RateLimitBundle\Application\Exception\RateLimitUnavailable;
use Phil\RateLimitBundle\Application\Exception\TooManyRequests;
use Phil\RateLimitBundle\Domain\Exception\UnknownLimiter;
use Phil\RateLimitBundle\Domain\ValueObject\Decision;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;

/**
 * The progressive ban: each refusal of a limiter consumes on the penalty limiter for the request's key, and the key
 * that passes the penalty limit is banned for a while, every request refused before the firewall runs.
 *
 * The key is the penalty limiter's strategy, read before the firewall and after it alike: one that reads the signed-in
 * user would ban an account its banned requests are never matched to, so the configuration refuses it. A penalty
 * limiter in observation logs the ban it would have made, and bans nothing. A ban and each request it refuses are
 * reported to the abuse channel, whose log keeps one line per client and route each window.
 *
 * When the storage fails — a `RuntimeException` of the penalty limiter, its lock or the list —, the ban follows the rule
 * of any other limiter: `RateLimitStoreFailed` is dispatched and an error logged. A request whose ban cannot be read is
 * refused or let through as the penalty limiter's `on_store_failure` says; a refusal that cannot be counted against its
 * key stands as it is.
 */
final readonly class Banishment
{
    /** The kind of abuse a ban reports. */
    public const string BANNED = 'rate_limit.banned';

    /** The kind of abuse a request refused while its key is banned reports. */
    public const string BAN_REFUSED = 'rate_limit.ban_refused';

    public function __construct(
        private Limiters $limiters,
        private KeyResolvers $keys,
        private BanList $bans,
        /** The limiter that counts the refusals of a key. */
        private string $penalty,
        /** How long a ban lasts, in seconds. */
        private int $seconds,
        private ?EventDispatcherInterface $events = null,
        private ?LoggerInterface $logger = null,
        private ?AbuseReporter $abuse = null,
    ) {
    }

    /**
     * @throws TooManyRequests      while the request's key is banned, with the seconds left as its `Retry-After`
     * @throws RateLimitUnavailable when the ban cannot be read and the penalty limiter refuses what it cannot count
     * @throws UnknownLimiter       when the penalty limiter or its strategy is not declared
     */
    public function check(Request $request): void
    {
        $key = $this->keyOf($request);

        if (null === $key) {
            return;
        }

        try {
            $left = $this->bans->secondsLeft($key);
        } catch (RuntimeException $runtimeException) {
            $this->unread($request, $runtimeException);

            return;
        }

        if ($left > 0) {
            $this->abuse?->report(self::BAN_REFUSED, $request, ['limiter' => $this->penalty, 'retry_after' => $left]);

            throw new TooManyRequests(Decision::refused(null, 0, $left, $left)->named($this->penalty));
        }
    }

    /**
     * Counts a refusal against the request's key, and bans the key once the penalty limiter refuses it.
     *
     * @throws UnknownLimiter when the penalty limiter or its strategy is not declared
     */
    public function penalize(Request $request): void
    {
        $key = $this->keyOf($request);

        if (null === $key) {
            return;
        }

        $penalty = $this->limiters->get($this->penalty);
        $observes = $this->limiters->observes($this->penalty);

        try {
            if ($penalty->consume($key, $this->limiters->amountOf($this->penalty), $request)->accepted) {
                return;
            }

            if (!$observes) {
                $this->bans->ban($key, $this->seconds);
            }
        } catch (RuntimeException $runtimeException) {
            // The limiter whose refusal was to be counted refuses the request in any case.
            $this->storeFailed($request, true, 'the refusal was not counted against its key', $runtimeException);

            return;
        }

        $route = $this->routeOf($request);
        $context = ['limiter' => $this->penalty, 'route' => $route, 'seconds' => $this->seconds];

        if ($observes) {
            $this->logger?->warning('The penalty limit "{limiter}" in observation would have banned a key for {seconds} seconds.', $context);

            return;
        }

        $this->events?->dispatch(new KeyBanned($this->penalty, $key, $this->seconds, $route));
        $this->abuse?->report(self::BANNED, $request, ['limiter' => $this->penalty, 'seconds' => $this->seconds]);
        $this->logger?->warning('The penalty limit "{limiter}" banned a key for {seconds} seconds.', $context);
    }

    /**
     * @throws RateLimitUnavailable when the penalty limiter refuses what it cannot count
     */
    private function unread(Request $request, RuntimeException $failure): void
    {
        $denied = !$this->limiters->observes($this->penalty) && $this->limiters->storeFailureOf($this->penalty)->denies($request->isMethodSafe(), false);
        $this->storeFailed($request, $denied, $denied ? 'the request was refused' : 'the request was let through', $failure);

        if ($denied) {
            throw new RateLimitUnavailable($this->penalty, RateLimitEnforcer::STORE_FAILURE_RETRY_AFTER, $failure);
        }
    }

    private function storeFailed(Request $request, bool $denied, string $outcome, RuntimeException $failure): void
    {
        $route = $this->routeOf($request);
        $this->events?->dispatch(new RateLimitStoreFailed($this->penalty, $denied, $route));
        $this->logger?->error('The storage of the ban by "{limiter}" failed: {outcome}.', [
            'limiter' => $this->penalty,
            'outcome' => $outcome,
            'route' => $route,
            'exception' => $failure,
        ]);
    }

    private function routeOf(Request $request): ?string
    {
        $route = $request->attributes->get('_route');

        return \is_string($route) ? $route : null;
    }

    private function keyOf(Request $request): ?string
    {
        $key = $this->keys->get($this->limiters->keyOf($this->penalty))->keyOf($request);

        return null === $key ? null : RateLimitEnforcer::bounded($key);
    }
}
