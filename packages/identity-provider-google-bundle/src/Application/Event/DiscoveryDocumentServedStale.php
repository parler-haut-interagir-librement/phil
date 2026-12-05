<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Application\Event;

use DateTimeImmutable;

/**
 * A discovery document of Google could not be read again once its freshness ended, and the last copy kept was served in
 * its place: dispatched each time it is, at most once a minute per document while Google stays unreachable. `document`
 * says which — `sign-in` for Google's OpenID Connect discovery document, `risc` for the configuration document of
 * Cross-Account Protection —, `staleSince` when its 24 hours of freshness ended, and `servedUntil` the last moment the
 * copy may still be served, 24 hours later.
 */
final readonly class DiscoveryDocumentServedStale
{
    public const string SIGN_IN = 'sign-in';

    public const string RISC = 'risc';

    public function __construct(
        public string $document,
        public DateTimeImmutable $staleSince,
        public DateTimeImmutable $servedUntil,
    ) {
    }
}
