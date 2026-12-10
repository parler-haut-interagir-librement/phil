<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Contract;

/**
 * What proves to Google's token endpoint that the application may read: a service account's signed assertion, or a
 * person's refresh token. `GoogleTokens` posts its fields.
 */
interface TokenGrantInterface
{
    /**
     * The form fields of the token request, `grant_type` among them.
     *
     * @param int $now the Unix time of the request
     *
     * @return array<string, string>
     */
    public function tokenRequest(int $now): array;
}
