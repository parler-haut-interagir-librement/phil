<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Fixture;

use Override;
use Phil\McpBundle\Application\Contract\ApprovalStore;
use Phil\McpBundle\Domain\Approval\Approval;

final class InMemoryApprovalStore implements ApprovalStore
{
    /** @var array<string, Approval> */
    public array $approvals = [];

    public int $saves = 0;

    /** How many approvals were saved while the lock was not held. */
    public int $unlockedSaves = 0;

    public function __construct(
        private readonly ?CountingLock $lock = null,
    ) {
    }

    #[Override]
    public function save(Approval $approval): void
    {
        $this->approvals[$approval->id] = clone $approval;
        ++$this->saves;

        if (false === $this->lock?->held) {
            ++$this->unlockedSaves;
        }
    }

    #[Override]
    public function find(string $id): ?Approval
    {
        return isset($this->approvals[$id]) ? clone $this->approvals[$id] : null;
    }

    #[Override]
    public function all(): array
    {
        return array_values(array_map(static fn (Approval $approval): Approval => clone $approval, $this->approvals));
    }
}
