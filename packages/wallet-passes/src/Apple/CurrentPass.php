<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

use DateTimeImmutable;

/**
 * A pass as it is now, and when it last changed.
 */
final readonly class CurrentPass
{
    public function __construct(
        public ApplePass $pass,
        public DateTimeImmutable $changedAt,
    ) {
    }
}
