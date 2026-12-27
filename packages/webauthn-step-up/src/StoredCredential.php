<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp;

use InvalidArgumentException;
use Phil\Webauthn\PublicKey;

/**
 * A passkey the application keeps for a person: its credential identifier in raw bytes, its public key, the signature
 * counter of its last use, 0 when it keeps none, and the user handle and backup eligibility (the flag BE) it was
 * registered with. An eligibility given is checked at each confirmation, since it never changes.
 *
 * Nothing has a default: a value left out would turn its check off without a word. An application that does not know the
 * user handle or the eligibility says so with null, and that check is not made.
 */
final readonly class StoredCredential
{
    public const int MAX_ID = 1023;

    public function __construct(
        public string $id,
        public PublicKey $publicKey,
        public int $signCount,
        public ?string $userHandle,
        public ?bool $backupEligible,
    ) {
        if ('' === $id || \strlen($id) > self::MAX_ID) {
            throw new InvalidArgumentException('A credential identifier holds 1 to 1023 bytes.');
        }

        if ($signCount < 0 || $signCount > 0xFFFFFFFF) {
            throw new InvalidArgumentException('A signature counter is an unsigned 32-bit integer.');
        }
    }
}
