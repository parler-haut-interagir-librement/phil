<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Application;

use Override;
use Phil\GuardianConsent\Exception\InvalidConfiguration;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsentBundle\Application\Contract\GuardianIdentifiers;
use SensitiveParameter;

/**
 * A guardian is the HMAC-SHA256 of their address in lowercase, under a key of the application: the same address, in any
 * case, is the same guardian, and the identifier reveals no address to whoever reads the proofs without the key.
 * Changing the key makes every guardian a new one, who may no longer withdraw what they granted before.
 */
final readonly class KeyedGuardianIdentifiers implements GuardianIdentifiers
{
    public const int MIN_KEY_LENGTH = 32;

    public const string PREFIX = 'guardian-';

    /** What sets these hashes apart from those of another use of the same key. */
    private const string CONTEXT = "phil/guardian-consent-bundle\0guardian\0";

    /**
     * @throws InvalidConfiguration when the key is shorter than 32 bytes
     */
    public function __construct(
        #[SensitiveParameter]
        private string $key,
    ) {
        if (\strlen($key) < self::MIN_KEY_LENGTH) {
            throw InvalidConfiguration::because(\sprintf("The key of the guardians' identifiers is at least %d bytes: read it from the secrets vault.", self::MIN_KEY_LENGTH));
        }
    }

    #[Override]
    public function of(#[SensitiveParameter] string $email): GuardianId
    {
        return new GuardianId(self::PREFIX.hash_hmac('sha256', self::CONTEXT.mb_strtolower($email, 'UTF-8'), $this->key));
    }
}
