<?php

declare(strict_types=1);

namespace Phil\SpamProtectionBundle\Tests\Unit\Fixture;

use Override;
use Phil\SpamProtectionBundle\Application\SubmissionRateLimiter;

/**
 * Accepts `limit` submissions per form and client, and records them; a former key read at its limit refuses.
 */
final class CountingRateLimiter implements SubmissionRateLimiter
{
    /** @var array<string, int> */
    public array $counts = [];

    /** @var list<string> the former keys read, as `scope|client` */
    public array $formerRead = [];

    public function __construct(
        private readonly int $limit,
    ) {
    }

    #[Override]
    public function consume(string $scope, string $client, array $formerClients = []): bool
    {
        $key = $scope.'|'.$client;
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
        $accepted = $this->counts[$key] <= $this->limit;

        foreach ($formerClients as $former) {
            $this->formerRead[] = $scope.'|'.$former;
            $accepted = $accepted && ($this->counts[$scope.'|'.$former] ?? 0) < $this->limit;
        }

        return $accepted;
    }
}
