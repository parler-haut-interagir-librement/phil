<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Activity;

use DateTimeImmutable;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;

/**
 * One event of an account as the audit trail kept it: what happened, when, and the identifiers recorded with it.
 */
final readonly class ActivityEntry
{
    /**
     * @param array<string, scalar|null> $fields the identifiers of the event; empty when the log cannot read them back
     */
    public function __construct(
        public IdentityEventType $type,
        public DateTimeImmutable $at,
        public array $fields = [],
    ) {
    }

    /**
     * The group of the page the event belongs to; `null` for an event the page leaves out.
     */
    public function kind(): ?ActivityKind
    {
        return $this->type->activityKind();
    }

    /**
     * The session the event happened in, when the trail recorded one.
     */
    public function session(): ?string
    {
        $session = $this->fields['session'] ?? null;

        return \is_string($session) ? $session : null;
    }

    /**
     * The coarse name of the device, which the opening of a session records.
     */
    public function device(): ?string
    {
        $device = $this->fields['device'] ?? null;

        return \is_string($device) ? $device : null;
    }
}
