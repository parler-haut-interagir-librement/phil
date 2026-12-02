<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Contract;

use Phil\TrustLevels\PseudonymRecord;

/**
 * Where the moderation finds who wears a pseudonym. A record is never replaced: the first one of a pseudonym stays.
 */
interface PseudonymStoreInterface
{
    public function find(string $context, string $handle): ?PseudonymRecord;

    /**
     * Keeps the record unless the pseudonym is already recorded in its context.
     */
    public function add(PseudonymRecord $record): void;
}
