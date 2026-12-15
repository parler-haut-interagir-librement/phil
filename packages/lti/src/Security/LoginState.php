<?php

declare(strict_types=1);

namespace Phil\Lti\Security;

use DateTimeImmutable;

/**
 * What the tool remembers between the login initiation and the launch: the `state` it sent, the `nonce` the `id_token`
 * must carry, the platform it asked, the target of the launch, and the secret the browser that started the login keeps
 * for the launch, by which a launch posted from another browser is refused (OpenID Connect Core 1.0, section 3.1.2.1:
 * the `state` binds the response to the browser session).
 */
final readonly class LoginState
{
    public function __construct(
        public string $state,
        public string $nonce,
        public string $issuer,
        public string $clientId,
        public string $targetLinkUri,
        public DateTimeImmutable $expiresAt,
        public string $browserBinding,
    ) {
    }
}
