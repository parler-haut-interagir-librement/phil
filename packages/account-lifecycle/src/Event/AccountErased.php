<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Event;

use DateTimeImmutable;
use Phil\AccountLifecycle\EraseMode;

/**
 * An account was erased at the end of its notice. Identifiers only.
 */
final readonly class AccountErased
{
    public function __construct(
        public string $accountId,
        public EraseMode $mode,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
