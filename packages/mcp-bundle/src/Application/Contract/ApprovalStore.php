<?php

declare(strict_types=1);

namespace Phil\McpBundle\Application\Contract;

use Phil\McpBundle\Domain\Approval\Approval;

/**
 * Where approvals wait for a person, and are kept until they expire.
 */
interface ApprovalStore
{
    public function save(Approval $approval): void;

    public function find(string $id): ?Approval;

    /**
     * @return list<Approval> every approval kept, the oldest first
     */
    public function all(): array;
}
