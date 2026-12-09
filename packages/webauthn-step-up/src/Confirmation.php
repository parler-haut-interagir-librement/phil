<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp;

/**
 * A passkey confirmation that held: who confirmed, the digest of the action confirmed, when, with which passkey, and
 * whether that passkey is synced between devices (backed up) rather than bound to one authenticator.
 */
final readonly class Confirmation
{
    public function __construct(
        public string $user,
        public string $actionDigest,
        public int $confirmedAt,
        public string $credentialId,
        public bool $backedUp,
    ) {
    }
}
