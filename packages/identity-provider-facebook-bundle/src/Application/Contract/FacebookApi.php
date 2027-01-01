<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Application\Contract;

use Phil\IdentityProviderFacebookBundle\Application\Exception\FacebookUnreachable;
use SensitiveParameter;

/**
 * The two calls of a sign-in to Facebook: the code for an access token, then the token for the person's profile.
 */
interface FacebookApi
{
    /**
     * @return string the access token, for the call that follows only
     *
     * @throws FacebookUnreachable when Facebook refuses the code, or gives no answer that can be read
     */
    public function exchange(#[SensitiveParameter] string $code, string $redirectUri, #[SensitiveParameter] string $codeVerifier): string;

    /**
     * @return array<array-key, mixed> the user, as Facebook gives it
     *
     * @throws FacebookUnreachable when Facebook refuses the token, or gives no answer that can be read
     */
    public function profile(#[SensitiveParameter] string $accessToken): array;
}
