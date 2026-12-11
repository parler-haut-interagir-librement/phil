<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Fixtures;

use DateTimeImmutable;
use Phil\AccountLifecycle\AccountSnapshot;
use Phil\AccountLifecycle\Contract\AccountSourceInterface;

/**
 * A faulty source that ignores the cursor and gives the same full page every time.
 */
final class RepeatingAccountSource implements AccountSourceInterface
{
    public int $calls = 0;

    public function find(string $accountId): ?AccountSnapshot
    {
        return null;
    }

    public function inactiveSince(DateTimeImmutable $before, ?string $after, int $limit): array
    {
        ++$this->calls;

        return array_map(static fn (int $i): AccountSnapshot => new AccountSnapshot(\sprintf('r%03d', $i), new DateTimeImmutable('2020-01-01'), true), range(1, $limit));
    }

    public function markActive(string $accountId, DateTimeImmutable $at): void
    {
    }
}
