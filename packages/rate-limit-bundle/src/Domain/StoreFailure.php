<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Domain;

/**
 * What a limiter does when its storage fails — Redis or the database unreachable, a lock that cannot be taken — and it
 * cannot count: refuse the request, or let it through uncounted.
 */
enum StoreFailure: string
{
    /**
     * By the request: a form's submission or a request that changes something — a payment, a sign-up, a message — is
     * refused, since letting it through uncounted opens the door the limit guards; a read goes through, since refusing
     * it takes the site down with its storage.
     */
    case Auto = 'auto';

    /** Every request is refused. */
    case Deny = 'deny';

    /** Every request goes through, uncounted. */
    case Allow = 'allow';

    /**
     * @param bool $safe whether the request's method is safe (RFC 9110 § 9.2.1): `GET`, `HEAD`, `OPTIONS`, `TRACE`
     * @param bool $form whether the request is a form's submission
     */
    public function denies(bool $safe, bool $form): bool
    {
        return match ($this) {
            self::Deny => true,
            self::Allow => false,
            self::Auto => $form || !$safe,
        };
    }
}
