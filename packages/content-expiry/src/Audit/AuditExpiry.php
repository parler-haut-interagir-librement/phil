<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Audit;

use DateTimeInterface;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Event\ContentExpired;
use Phil\ContentExpiry\Event\ContentVerified;
use Phil\ContentExpiry\Event\ExpiryClosed;
use Phil\ContentExpiry\Event\ExpiryPlanned;

/**
 * Writes what expired, was verified, planned and closed to the trail of phil/audit-bundle: the content as the subject,
 * the person as the actor, none for what the scheduler did.
 */
final readonly class AuditExpiry
{
    public function __construct(
        private AuditTrail $trail,
        private string $segment = 'content',
    ) {
    }

    public function onExpired(ContentExpired $event): void
    {
        $this->record('content.expired', null, $event->publication, ['action' => $event->action, 'target' => $event->target]);
    }

    public function onVerified(ContentVerified $event): void
    {
        $this->record('content.verified', $event->actor, $event->publication, ['version' => $event->version]);
    }

    public function onPlanned(ExpiryPlanned $event): void
    {
        $this->record('content.expiry.planned', $event->actor, $event->publication, [
            'visible_from' => $event->visibleFrom?->format(DateTimeInterface::ATOM),
            'expires_at' => $event->expiresAt?->format(DateTimeInterface::ATOM),
            'action' => $event->action,
        ]);
    }

    public function onClosed(ExpiryClosed $event): void
    {
        $this->record('content.expiry.closed', null, $event->publication, ['reason' => $event->reason->value]);
    }

    /**
     * @param array<string, int|string|null> $fields
     */
    private function record(string $action, ?string $actor, Publication $publication, array $fields): void
    {
        $this->trail->record(
            $this->segment,
            ['locale' => $publication->locale->value, ...$fields],
            Facts::of($action, $actor, Subject::of('content', $publication->reference->toString())),
        );
    }
}
