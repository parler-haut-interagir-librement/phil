<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use JsonException;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;

/**
 * The claims of a verified Apple ID token mapped to the identity the bundle links: the subject, the address and whether
 * it can be trusted, and the name when it was asked for.
 *
 * The address comes from the ID token only, never from the `user` field of the answer, which nothing signs. It is handed
 * over as verified only when `email_verified` is true and Apple is its authority: a private relay address, or an
 * `icloud.com`, `me.com` or `mac.com` one. Any other address is handed over unverified, so the bundle never links it to
 * an existing account by its address.
 *
 * Apple gives the name only on the first sign-in, in the `user` field of the answer: it is read once the ID token was
 * checked, 4 KiB at most, its control and format characters replaced by spaces, and 200 characters kept.
 */
final readonly class AppleClaims
{
    /** The longest address, RFC 5321. */
    public const int MAX_EMAIL_LENGTH = 254;

    /** The longest name kept, in characters. */
    public const int MAX_NAME_LENGTH = 200;

    /** The longest `user` field read, in bytes. */
    public const int MAX_USER_LENGTH = 4096;

    public function __construct(
        private AppleSettings $settings,
    ) {
    }

    /**
     * @param array<array-key, mixed> $claims the claims of the ID token, its signature, issuer, audience, times and
     *                                        nonce checked
     * @param mixed                   $user   the `user` field of the answer, a JSON object on the first sign-in only
     *
     * @throws Refused when the subject is missing
     */
    public function identity(array $claims, mixed $user = null): ExternalIdentity
    {
        $subject = $claims['sub'] ?? null;

        if (!\is_string($subject) || 1 !== preg_match('/^[\x21-\x7e]{1,255}$/D', $subject)) {
            throw Refused::because('external.failed');
        }

        $email = $this->email($claims['email'] ?? null);

        return new ExternalIdentity(
            AppleSettings::NAME,
            $subject,
            $email,
            null !== $email && $this->isVerified($claims['email_verified'] ?? null) && $this->isAuthoritative($email),
            $this->settings->asksName() ? $this->name($user) : null,
        );
    }

    private function email(mixed $email): ?string
    {
        if (!\is_string($email) || \strlen($email) > self::MAX_EMAIL_LENGTH || 1 !== preg_match('/^[^@\s]+@[^@\s]+$/D', $email)) {
            return null;
        }

        return $email;
    }

    /**
     * Apple's ID tokens carry the string "true" or a boolean.
     */
    private function isVerified(mixed $verified): bool
    {
        return true === $verified || 'true' === $verified;
    }

    private function isAuthoritative(string $email): bool
    {
        return \in_array(strtolower(explode('@', $email)[1]), AppleSettings::AUTHORITATIVE_DOMAINS, true);
    }

    private function name(mixed $user): ?string
    {
        if (!\is_string($user) || \strlen($user) > self::MAX_USER_LENGTH) {
            return null;
        }

        try {
            $decoded = json_decode($user, true, 4, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        $name = \is_array($decoded) && \is_array($decoded['name'] ?? null) ? $decoded['name'] : [];
        $parts = array_filter([$name['firstName'] ?? null, $name['lastName'] ?? null], \is_string(...));
        $name = trim((string) preg_replace('/[\p{Cc}\p{Cf}\s]+/u', ' ', implode(' ', $parts)));

        return '' === $name ? null : mb_substr($name, 0, self::MAX_NAME_LENGTH);
    }
}
