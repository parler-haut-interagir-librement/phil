<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Application\Identity;

/**
 * Who acts for the user, as the `act` claim of RFC 8693 names them: a subject, and the issuer it belongs to when the
 * provider gives one. The actors nested in it acted before, and count for nothing.
 */
final readonly class ActingParty
{
    /** The longest `sub` OpenID Connect Core 1.0 allows. */
    private const int MAX_SUBJECT_LENGTH = 255;

    /**
     * @param string|null $subject null when the claim is there but names nobody
     */
    private function __construct(
        public ?string $subject,
        public ?string $issuer,
    ) {
    }

    /**
     * @param array<array-key, mixed> $claims
     *
     * @return self|null null when the user acts for themselves
     */
    public static function fromClaims(array $claims): ?self
    {
        $actor = $claims['act'] ?? null;
        if (null === $actor) {
            return null;
        }

        $subject = \is_array($actor) ? $actor['sub'] ?? null : null;
        $issuer = \is_array($actor) ? $actor['iss'] ?? null : null;

        return new self(
            \is_string($subject) && '' !== $subject && \strlen($subject) <= self::MAX_SUBJECT_LENGTH ? $subject : null,
            \is_string($issuer) && '' !== $issuer ? $issuer : null,
        );
    }
}
