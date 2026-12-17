<?php

declare(strict_types=1);

namespace Phil\McpBundle\Infrastructure\Cache;

use DateTimeImmutable;
use Override;
use Phil\McpBundle\Application\Contract\ApprovalStore;
use Phil\McpBundle\Domain\Approval\Approval;
use Phil\McpBundle\Domain\Approval\ApprovalStatus;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;

/**
 * Approvals in a PSR-6 cache pool, as plain arrays, each until it expires, with an index of their ids, read and
 * rewritten under the lock of `Approvals`. A pool that evicts an approval only makes the agent ask again: nothing runs
 * without one.
 */
final readonly class CacheApprovalStore implements ApprovalStore
{
    private const string INDEX = 'phil_mcp.approvals';

    private const string PREFIX = 'phil_mcp.approval.';

    public function __construct(
        private CacheItemPoolInterface $pool,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function save(Approval $approval): void
    {
        $this->pool->save($this->pool->getItem(self::PREFIX.$approval->id)->set($this->write($approval))->expiresAt($approval->expiresAt));

        // The index keeps the ids of the approvals still kept, the expired ones dropped on the way.
        $ids = array_keys(array_filter(array_map($this->find(...), $this->ids())));

        if (!\in_array($approval->id, $ids, true)) {
            $ids[] = $approval->id;
        }

        $this->pool->save($this->pool->getItem(self::INDEX)->set($ids));
    }

    #[Override]
    public function find(string $id): ?Approval
    {
        if (1 !== preg_match('/^[0-9a-f]{1,64}$/D', $id)) {
            return null;
        }

        $item = $this->pool->getItem(self::PREFIX.$id);
        $approval = $item->isHit() ? $this->read($item->get()) : null;

        return $approval instanceof Approval && !$approval->hasExpiredAt($this->clock->now()) ? $approval : null;
    }

    #[Override]
    public function all(): array
    {
        return array_values(array_filter(array_map($this->find(...), $this->ids())));
    }

    /**
     * @return array<string, string>
     */
    private function ids(): array
    {
        $item = $this->pool->getItem(self::INDEX);
        $stored = $item->isHit() ? $item->get() : null;
        $ids = [];

        foreach (\is_array($stored) ? $stored : [] as $id) {
            if (\is_string($id)) {
                $ids[$id] = $id;
            }
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function write(Approval $approval): array
    {
        return [
            'id' => $approval->id,
            'tool' => $approval->toolName,
            'arguments' => $approval->arguments,
            'caller' => $approval->callerId,
            'requested_at' => $approval->requestedAt->format(\DATE_ATOM),
            'expires_at' => $approval->expiresAt->format(\DATE_ATOM),
            'status' => $approval->status()->value,
            'decided_at' => $approval->decidedAt()?->format(\DATE_ATOM),
            'owner' => $approval->owner,
        ];
    }

    private function read(mixed $stored): ?Approval
    {
        if (!\is_array($stored)
            || !\is_string($stored['id'] ?? null)
            || !\is_string($stored['tool'] ?? null)
            || !\is_array($stored['arguments'] ?? null)
            || !\is_string($stored['caller'] ?? null)
            || !\is_string($stored['requested_at'] ?? null)
            || !\is_string($stored['expires_at'] ?? null)
            || !\is_string($stored['status'] ?? null)
        ) {
            return null;
        }

        $status = ApprovalStatus::tryFrom($stored['status']);
        $requestedAt = DateTimeImmutable::createFromFormat(\DATE_ATOM, $stored['requested_at']);
        $expiresAt = DateTimeImmutable::createFromFormat(\DATE_ATOM, $stored['expires_at']);
        $decidedAt = \is_string($stored['decided_at'] ?? null) ? DateTimeImmutable::createFromFormat(\DATE_ATOM, $stored['decided_at']) : null;

        if (null === $status || false === $requestedAt || false === $expiresAt || false === $decidedAt) {
            return null;
        }

        $owner = $stored['owner'] ?? null;

        return new Approval($stored['id'], $stored['tool'], $stored['arguments'], $stored['caller'], $requestedAt, $expiresAt, $status, $decidedAt, \is_string($owner) ? $owner : null);
    }
}
