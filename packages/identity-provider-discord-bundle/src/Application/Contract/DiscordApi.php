<?php

declare(strict_types=1);

namespace Phil\IdentityProviderDiscordBundle\Application\Contract;

use Phil\IdentityProviderDiscordBundle\Application\Exception\DiscordUnreachable;
use SensitiveParameter;

/**
 * The two calls of a sign-in to Discord: the code for an access token, then the token for the person's profile.
 */
interface DiscordApi
{
    /**
     * @return string the access token, for the call that follows only
     *
     * @throws DiscordUnreachable when Discord refuses the code, or gives no answer that can be read
     */
    public function exchange(#[SensitiveParameter] string $code, string $redirectUri, #[SensitiveParameter] string $codeVerifier): string;

    /**
     * @return array<array-key, mixed> the user, as Discord gives it
     *
     * @throws DiscordUnreachable when Discord refuses the token, or gives no answer that can be read
     */
    public function profile(#[SensitiveParameter] string $accessToken): array;
}
