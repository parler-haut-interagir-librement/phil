<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Audit;

use DateTimeImmutable;
use Override;
use Phil\AuditBundle\Application\AuditLog;
use Phil\AuditBundle\Application\Contract\PayloadReader;
use Phil\AuditBundle\Domain\Read\AuditQuery;
use Phil\IdentityProviderBundle\Application\Activity\ActivityEntry;
use Phil\IdentityProviderBundle\Application\Contract\ActivityLog;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;

/**
 * The events {@see AuditBundleRecorder} wrote, read back from `phil/audit-bundle`: the rows of the segment whose actor
 * is the account, held to the current tenant by `AuditLog`. The payload is read through the application's
 * `PayloadReader`, the inverse of its serializer, or else as JSON ({@see JsonPayloadReader}); a payload the reader
 * cannot read leaves the event with its action and instant alone.
 */
final readonly class AuditBundleActivityLog implements ActivityLog
{
    private PayloadReader $payloads;

    public function __construct(
        private AuditLog $log,
        ?PayloadReader $payloads = null,
        private string $segment = AuditBundleRecorder::SEGMENT,
    ) {
        $this->payloads = $payloads ?? new JsonPayloadReader();
    }

    #[Override]
    public function entries(string $accountId, DateTimeImmutable $since): iterable
    {
        $query = AuditQuery::all()->byActor($accountId)->inSegment($this->segment)->withAction('identity.', true)->between($since, null);

        foreach ($this->log->each($query) as $row) {
            $type = IdentityEventType::tryFrom($row->facts->action ?? '');

            if ($type instanceof IdentityEventType) {
                yield new ActivityEntry($type, $row->recordedAt, $this->payloads->fields($row) ?? []);
            }
        }
    }
}
