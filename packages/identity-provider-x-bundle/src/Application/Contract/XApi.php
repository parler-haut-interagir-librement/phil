<?php

declare(strict_types=1);

namespace Phil\IdentityProviderXBundle\Application\Contract;

use Phil\IdentityProviderXBundle\Application\Exception\XUnreachable;
use SensitiveParameter;

/**
 * The two calls of a sign-in to X: the code for an access token, then the token for the person's profile.
 */
interface XApi
{
    /**
     * @return string the access token, for the call that follows only
     *
     * @throws XUnreachable when X refuses the code, or gives no answer that can be read
     */
    public function exchange(#[SensitiveParameter] string $code, string $redirectUri, #[SensitiveParameter] string $codeVerifier): string;

    /**
     * @return array<array-key, mixed> the user, as X gives it
     *
     * @throws XUnreachable when X refuses the token, or gives no answer that can be read
     */
    public function profile(#[SensitiveParameter] string $accessToken): array;
}
