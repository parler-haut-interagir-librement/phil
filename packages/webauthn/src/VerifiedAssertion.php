<?php

declare(strict_types=1);

namespace Phil\Webauthn;

/**
 * What a verified assertion proved: the counter to store, whether the authenticator verified the person by a PIN or
 * a biometric, and whether the passkey may be or is synced between devices.
 */
final readonly class VerifiedAssertion
{
    /** RFC 8176: a proof of possession of a key kept in hardware. */
    public const string HARDWARE_KEY = 'hwk';

    /** RFC 8176: a proof of possession of a key kept in software, which a synced passkey is. */
    public const string SOFTWARE_KEY = 'swk';

    public function __construct(
        public int $signCount,
        public bool $userVerified,
        public bool $backupEligible,
        public bool $backedUp,
    ) {
    }

    /**
     * The RFC 8176 method of the key: `swk` for a passkey backed up, and so copied off its authenticator, else `hwk`.
     *
     * @return self::HARDWARE_KEY|self::SOFTWARE_KEY
     */
    public function keyMethod(): string
    {
        return $this->backedUp ? self::SOFTWARE_KEY : self::HARDWARE_KEY;
    }
}
