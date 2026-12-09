<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Contract;

use Phil\WebauthnStepUp\StoredCredential;

/**
 * Where the application keeps its passkeys, whatever registered them: the package reads them and records each use.
 */
interface CredentialSource
{
    /**
     * The passkeys of a person, by the identifier the application gives them, such as Symfony's user identifier.
     *
     * @return list<StoredCredential>
     */
    public function credentialsOf(string $user): array;

    /**
     * Records that a passkey of the person confirmed an action, with the signature counter it sent.
     */
    public function recordUse(string $user, string $credentialId, int $signCount): void;
}
