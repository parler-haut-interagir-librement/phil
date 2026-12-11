<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Fixtures;

use DateTimeImmutable;
use Phil\AccountLifecycle\AccountSnapshot;
use Phil\AccountLifecycle\Contract\AccountSourceInterface;

/**
 * Accounts in memory; the pages it gave and the activity it recorded are kept for the assertions.
 */
final class InMemoryAccountSource implements AccountSourceInterface
{
    /** @var array<string, AccountSnapshot> */
    public array $accounts = [];

    /** @var list<array{?string, int}> */
    public array $pages = [];

    public function add(AccountSnapshot ...$accounts): void
    {
        foreach ($accounts as $account) {
            $this->accounts[$account->id] = $account;
        }
    }

    public function remove(string $accountId): void
    {
        unset($this->accounts[$accountId]);
    }

    public function find(string $accountId): ?AccountSnapshot
    {
        return $this->accounts[$accountId] ?? null;
    }

    public function inactiveSince(DateTimeImmutable $before, ?string $after, int $limit): array
    {
        $this->pages[] = [$after, $limit];
        $accounts = array_filter(
            $this->accounts,
            static fn (AccountSnapshot $account): bool => $account->inactiveSince() <= $before && (null === $after || strcmp($account->id, $after) > 0),
        );
        usort($accounts, static fn (AccountSnapshot $a, AccountSnapshot $b): int => strcmp($a->id, $b->id));

        return \array_slice($accounts, 0, $limit);
    }

    public function markActive(string $accountId, DateTimeImmutable $at): void
    {
        $account = $this->accounts[$accountId];
        $this->accounts[$accountId] = new AccountSnapshot($account->id, $at, $account->verifiedContact, $account->relationEndedAt, $account->tags, $account->guardians, $account->wards);
    }
}
