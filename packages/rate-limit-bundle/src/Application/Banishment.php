<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Application;

use Phil\RateLimitBundle\Application\Contract\BanList;
use Phil\RateLimitBundle\Application\Event\KeyBanned;
use Phil\RateLimitBundle\Application\Exception\TooManyRequests;
use Phil\RateLimitBundle\Domain\Exception\UnknownLimiter;
use Phil\RateLimitBundle\Domain\ValueObject\Decision;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * The progressive ban: each refusal of a limiter consumes on the penalty limiter for the request's key, and the key
 * that passes the penalty limit is banned for a while, every request refused before the firewall runs.
 *
 * The key is the penalty limiter's strategy, read before the firewall and after it alike: one that reads the signed-in
 * user would ban an account its banned requests are never matched to, so the configuration refuses it. A penalty
 * limiter in observation logs the ban it would have made, and bans nothing. A ban and each request it refuses are
 * reported to the abuse channel, whose log keeps one line per client and route each window.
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
     * @throws TooManyRequests while the request's key is banned, with the seconds left as its `Retry-After`
     * @throws UnknownLimiter  when the penalty limiter or its strategy is not declared
     */
    public function check(Request $request): void
    {
        $key = $this->keyOf($request);

        if (null === $key) {
            return;
        }

        $left = $this->bans->secondsLeft($key);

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

        if (null === $key || $this->limiters->get($this->penalty)->consume($key, $this->limiters->amountOf($this->penalty), $request)->accepted) {
            return;
        }

        $route = $request->attributes->get('_route');
        $route = \is_string($route) ? $route : null;

        $context = ['limiter' => $this->penalty, 'route' => $route, 'seconds' => $this->seconds];

        if ($this->limiters->observes($this->penalty)) {
            $this->logger?->warning('The penalty limit "{limiter}" in observation would have banned a key for {seconds} seconds.', $context);

            return;
        }

        $this->bans->ban($key, $this->seconds);
        $this->events?->dispatch(new KeyBanned($this->penalty, $key, $this->seconds, $route));
        $this->abuse?->report(self::BANNED, $request, ['limiter' => $this->penalty, 'seconds' => $this->seconds]);
        $this->logger?->warning('The penalty limit "{limiter}" banned a key for {seconds} seconds.', $context);
    }

    private function keyOf(Request $request): ?string
    {
        $key = $this->keys->get($this->limiters->keyOf($this->penalty))->keyOf($request);

        return null === $key ? null : RateLimitEnforcer::bounded($key);
    }
}
