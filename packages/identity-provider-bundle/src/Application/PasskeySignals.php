<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application;

/**
 * What the Signal API of WebAuthn tells the passkey provider of the browser about an account: the relying party, the
 * user handle and the credential identifiers in base64url, as the provider stored them, and the name and display name
 * the account's passkeys show — the address and the display name, as at registration.
 */
final readonly class PasskeySignals
{
    /**
     * @param string       $userId        the user handle, base64url
     * @param list<string> $credentialIds the passkeys the site still accepts for the account, base64url
     */
    public function __construct(
        public string $rpId,
        public string $userId,
        public array $credentialIds,
        public string $name,
        public string $displayName,
    ) {
    }
}
