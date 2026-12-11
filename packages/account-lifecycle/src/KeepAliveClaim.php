<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use DateTimeImmutable;

/**
 * What a verified keep-alive token says: the account, and the second its warning went out.
 */
final readonly class KeepAliveClaim
{
    public function __construct(
        public string $accountId,
        public DateTimeImmutable $warnedAt,
    ) {
    }
}
