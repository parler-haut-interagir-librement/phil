<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Infrastructure\RateLimit;

use Override;
use Phil\CommerceQuickOrderBundle\Application\Port\QuickOrderThrottle;
use Phil\CommerceQuickOrderBundle\Domain\ThrottledAction;
use Phil\RateLimitBundle\Application\Exception\TooManyRequests;
use Phil\RateLimitBundle\Application\RateLimitEnforcer;
use Phil\RateLimitBundle\Domain\ValueObject\Rule;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * `QuickOrderThrottle` on the limiters of `phil/rate-limit-bundle`, one per action, counted for the main request under
 * each limiter's own key and consuming what the action weighs: a refusal is that bundle's `TooManyRequests`, answered
 * `429` with `Retry-After`, dispatched and reported to the abuse channel as any of its refusals.
 *
 * An action without a limiter, or outside a request — a console command, a worker — is never counted. A limiter
 * smaller than the heaviest paste, `max_lines`, would refuse that paste with symfony/rate-limiter's own error.
 */
final readonly class RateLimitThrottle implements QuickOrderThrottle
{
    /**
     * @param array<value-of<ThrottledAction>, string|null> $limiters the name of each action's limiter, by action
     */
    public function __construct(
        private RateLimitEnforcer $enforcer,
        private RequestStack $requests,
        private array $limiters,
    ) {
    }

    /**
     * @throws TooManyRequests when the action's limiter refuses it
     */
    #[Override]
    public function hold(ThrottledAction $action, int $amount = 1): void
    {
        $limiter = $this->limiters[$action->value] ?? null;
        $request = $this->requests->getMainRequest();

        if (null === $limiter || !$request instanceof Request) {
            return;
        }

        $this->enforcer->enforce($request, [new Rule($limiter, $amount)]);
    }
}
