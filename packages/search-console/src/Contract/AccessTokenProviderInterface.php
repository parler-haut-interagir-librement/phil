<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Contract;

use Phil\SearchConsole\Exception\SearchConsoleException;

/**
 * Gives the OAuth 2.0 access token each request to Search Console carries, with the `webmasters.readonly` scope. The
 * package's `GoogleTokens` asks Google for one, from a service account or a person's refresh token; an application that
 * keeps its tokens elsewhere implements this.
 */
interface AccessTokenProviderInterface
{
    /**
     * A token valid for at least the next minute.
     *
     * @throws SearchConsoleException when no token can be had
     */
    public function accessToken(): string;
}
