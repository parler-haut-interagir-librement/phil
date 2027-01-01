<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Application\Contract;

/**
 * Erases what a `PersonalValueKeeper` kept of a person: the plaintexts and their salts, whichever row they belong to.
 * The commitments stay in the rows, and the chain still verifies.
 */
interface PersonalValueEraser
{
    /**
     * **Idempotent**: an erasure is run again after a failure, or after a backup is restored.
     *
     * @param string $account the identifier of the person's account, as the rows name it
     */
    public function forget(string $account): void;
}
