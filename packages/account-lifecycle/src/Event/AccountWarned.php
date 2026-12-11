<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Event;

use DateTimeImmutable;

/**
 * An inactive account was warned, or set on its way silently when no notice could reach it. Identifiers only.
 */
final readonly class AccountWarned
{
    public function __construct(
        public string $accountId,
        public DateTimeImmutable $eraseAt,
        public bool $silent,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
