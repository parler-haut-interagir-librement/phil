<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Fixtures;

use Closure;
use DateTimeImmutable;
use Phil\AccountLifecycle\AccountSnapshot;
use Phil\AccountLifecycle\Contract\AccountSourceInterface;

/**
 * Another process at work right after the runner first reads an account: a sign-in, a keep-alive link, a deletion
 * request, between the decision and what the runner does with it.
 */
final class RacingAccountSource implements AccountSourceInterface
{
    /**
     * @param Closure(): void $race
     */
    public function __construct(
        private readonly InMemoryAccountSource $inner,
        private ?Closure $race,
    ) {
    }

    public function find(string $accountId): ?AccountSnapshot
    {
        $account = $this->inner->find($accountId);
        $race = $this->race;
        $this->race = null;

        if (null !== $race) {
            $race();
        }

        return $account;
    }

    public function inactiveSince(DateTimeImmutable $before, ?string $after, int $limit): array
    {
        return $this->inner->inactiveSince($before, $after, $limit);
    }

    public function markActive(string $accountId, DateTimeImmutable $at): void
    {
        $this->inner->markActive($accountId, $at);
    }
}
