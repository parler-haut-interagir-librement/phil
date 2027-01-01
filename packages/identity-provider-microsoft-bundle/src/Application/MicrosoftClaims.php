<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Application;

use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;

/**
 * The claims of a verified ID token mapped to the identity the bundle links.
 *
 * The subject is the tenant and the object of the account in it, `tid:oid`: neither changes, and it holds when the
 * application is registered again, which `sub` does not. The address is always handed over as unverified: Microsoft
 * says it may be wrong, and the administrator of any tenant sets it as they like. The bundle therefore never links it to
 * an existing account.
 */
final readonly class MicrosoftClaims
{
    /** The longest address, RFC 5321. */
    public const int MAX_EMAIL_LENGTH = 254;

    /** The longest name kept, in characters. */
    public const int MAX_NAME_LENGTH = 200;

    public function __construct(
        private MicrosoftSettings $settings,
    ) {
    }

    /**
     * @param array<array-key, mixed> $claims the claims of an ID token whose signature, issuer and tenant hold
     *
     * @throws Refused when the tenant or the object is missing or out of shape
     */
    public function identity(array $claims): ExternalIdentity
    {
        $tenant = $claims['tid'] ?? null;
        $object = $claims['oid'] ?? null;

        if (!\is_string($tenant) || !\is_string($object) || !MicrosoftSettings::isTenantId($tenant) || !MicrosoftSettings::isTenantId($object)) {
            throw Refused::because('external.failed');
        }

        return new ExternalIdentity(
            MicrosoftSettings::NAME,
            $tenant.':'.$object,
            $this->email($claims['email'] ?? null),
            false,
            $this->settings->requestProfile ? $this->name($claims['name'] ?? null) : null,
        );
    }

    private function email(mixed $email): ?string
    {
        if (!\is_string($email) || \strlen($email) > self::MAX_EMAIL_LENGTH || 1 !== preg_match('/^[^@\s]+@[^@\s]+$/D', $email)) {
            return null;
        }

        return $email;
    }

    private function name(mixed $name): ?string
    {
        if (!\is_string($name) || !mb_check_encoding($name, 'UTF-8')) {
            return null;
        }

        $name = trim((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $name));

        return '' === $name ? null : mb_substr($name, 0, self::MAX_NAME_LENGTH);
    }
}
