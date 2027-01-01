<?php

declare(strict_types=1);

namespace Phil\IdentityProviderXBundle\Application;

use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;

/**
 * The user X describes mapped to the identity the bundle links: the identifier, the address when there is one, and
 * the name only when it was asked for.
 *
 * The address is always handed over as unverified: X gives `confirmed_email` only for an account that has one; X is not the authority of that address.
 * The bundle therefore never links it to an existing account.
 */
final readonly class XProfile
{
    /** The longest address, RFC 5321. */
    public const int MAX_EMAIL_LENGTH = 254;

    /** The longest name kept, in characters. */
    public const int MAX_NAME_LENGTH = 200;

    public function __construct(
        private XSettings $settings,
    ) {
    }

    /**
     * @param array<array-key, mixed> $user the user, as X gives it
     *
     * @throws Refused when the identifier is missing or out of shape
     */
    public function identity(array $user): ExternalIdentity
    {
        $subject = $user['id'] ?? null;

        if (!\is_string($subject) || 1 !== preg_match('/^[0-9]{1,20}$/D', $subject)) {
            throw Refused::because('external.failed');
        }

        return new ExternalIdentity(
            XSettings::NAME,
            $subject,
            $this->email($user['confirmed_email'] ?? null),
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
