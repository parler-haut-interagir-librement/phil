<?php

declare(strict_types=1);

namespace Phil\SpamProtectionBundle\Infrastructure\RateLimit;

use Override;
use Phil\SpamProtectionBundle\Application\SubmissionRateLimiter;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * The rate limit of a Symfony rate limiter the application configures, counted per form and per client key.
 *
 * A key the client had before a rotation of the secret is read with a request of no token: one it used up still
 * refuses, so that rotating the secret never frees a client over its limit.
 */
final readonly class SymfonySubmissionRateLimiter implements SubmissionRateLimiter
{
    public function __construct(
        private RateLimiterFactoryInterface $factory,
    ) {
    }

    #[Override]
    public function consume(string $scope, string $client, array $formerClients = []): bool
    {
        $accepted = $this->factory->create($scope.'|'.$client)->consume()->isAccepted();

        foreach ($formerClients as $former) {
            $accepted = $accepted && 0 < $this->factory->create($scope.'|'.$former)->consume(0)->getRemainingTokens();
        }

        return $accepted;
    }
}
