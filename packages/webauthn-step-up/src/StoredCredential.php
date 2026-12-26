<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp;

use InvalidArgumentException;
use Phil\Webauthn\PublicKey;

/**
 * A passkey the application keeps for a person: its credential identifier in raw bytes, its public key, the signature
 * counter of its last use, and the user handle and backup eligibility (the flag BE) it was registered with, when the
 * application knows them. An eligibility given is checked at each confirmation, since it never changes.
 */
final readonly class StoredCredential
{
    public const int MAX_ID = 1023;

    public function __construct(
        public string $id,
        public PublicKey $publicKey,
        public int $signCount = 0,
        public ?string $userHandle = null,
        public ?bool $backupEligible = null,
    ) {
        if ('' === $id || \strlen($id) > self::MAX_ID) {
            throw new InvalidArgumentException('A credential identifier holds 1 to 1023 bytes.');
        }

        if ($signCount < 0 || $signCount > 0xFFFFFFFF) {
            throw new InvalidArgumentException('A signature counter is an unsigned 32-bit integer.');
        }
    }
}
