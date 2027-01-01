<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Application;

use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;

/**
 * The user Facebook describes mapped to the identity the bundle links: the identifier, the address when there is one, and
 * the name only when it was asked for.
 *
 * The address is always handed over as unverified: Facebook leaves the address out when the account has no valid one, and says nothing of how it was verified.
 * The bundle therefore never links it to an existing account.
 */
final readonly class FacebookProfile
{
    /** The longest address, RFC 5321. */
    public const int MAX_EMAIL_LENGTH = 254;

    /** The longest name kept, in characters. */
    public const int MAX_NAME_LENGTH = 200;

    public function __construct(
        private FacebookSettings $settings,
    ) {
    }

    /**
     * @param array<array-key, mixed> $user the user, as Facebook gives it
     *
     * @throws Refused when the identifier is missing or out of shape
     */
    public function identity(array $user): ExternalIdentity
    {
        $subject = $user['id'] ?? null;

        if (!\is_string($subject) || 1 !== preg_match('/^[0-9]{1,32}$/D', $subject)) {
            throw Refused::because('external.failed');
        }

        return new ExternalIdentity(
            FacebookSettings::NAME,
            $subject,
            $this->email($user['email'] ?? null),
            false,
            $this->settings->requestProfile ? $this->name($user['name'] ?? null) : null,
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
