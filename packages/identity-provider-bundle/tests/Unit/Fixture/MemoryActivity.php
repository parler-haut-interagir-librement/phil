<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\IdentityProviderBundle\Application\Activity\ActivityEntry;
use Phil\IdentityProviderBundle\Application\Contract\ActivityLog;
use Phil\IdentityProviderBundle\Application\Contract\AuditRecorder;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Psr\Clock\ClockInterface;

/**
 * A trail kept in memory that reads its events back, as an application's own recorder and log would: for the recent
 * activity page without phil/audit-bundle.
 */
final class MemoryActivity implements AuditRecorder, ActivityLog
{
    /** @var list<array{DateTimeImmutable, string, ?string, array<string, bool|int|string|null>}> */
    private array $records = [];

    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    #[Override]
    public function record(string $action, ?string $accountId, array $fields = []): void
    {
        $this->records[] = [$this->clock->now(), $action, $accountId, $fields];
    }

    #[Override]
    public function entries(string $accountId, DateTimeImmutable $since): iterable
    {
        foreach (array_reverse($this->records) as [$at, $action, $actor, $fields]) {
            $type = IdentityEventType::tryFrom($action);

            if ($actor === $accountId && $at >= $since && $type instanceof IdentityEventType) {
                yield new ActivityEntry($type, $at, $fields);
            }
        }
    }

    public function reset(): void
    {
        $this->records = [];
    }
}
