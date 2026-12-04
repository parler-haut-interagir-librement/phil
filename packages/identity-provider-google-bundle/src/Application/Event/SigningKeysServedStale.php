<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Application\Event;

use DateTimeImmutable;

/**
 * Google's signing keys could not be read again once their freshness ended, and the last copy kept was served in their
 * place: dispatched each time it is, at most once a minute per set of keys while Google stays unreachable. `keys` says
 * which set — `sign-in` for the ID tokens, `risc` for the security event tokens —, `staleSince` when the freshness
 * Google gave them ended, and `servedUntil` the last moment the copy may still be served, 24 hours later.
 */
final readonly class SigningKeysServedStale
{
    public const string SIGN_IN = 'sign-in';

    public const string RISC = 'risc';

    public function __construct(
        public string $keys,
        public DateTimeImmutable $staleSince,
        public DateTimeImmutable $servedUntil,
    ) {
    }
}
