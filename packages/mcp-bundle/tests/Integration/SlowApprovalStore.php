<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Integration;

use Override;
use Phil\McpBundle\Application\Contract\ApprovalStore;
use Phil\McpBundle\Domain\Approval\Approval;

/**
 * Widens the window between reading the approvals and writing one back, so that racing processes overlap in it.
 */
final readonly class SlowApprovalStore implements ApprovalStore
{
    public function __construct(
        private ApprovalStore $inner,
        private int $microseconds,
    ) {
    }

    #[Override]
    public function save(Approval $approval): void
    {
        $this->inner->save($approval);
    }

    #[Override]
    public function find(string $id): ?Approval
    {
        return $this->inner->find($id);
    }

    #[Override]
    public function all(): array
    {
        $approvals = $this->inner->all();
        usleep($this->microseconds);

        return $approvals;
    }
}
