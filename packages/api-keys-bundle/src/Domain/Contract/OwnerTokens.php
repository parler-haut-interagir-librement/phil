<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Domain\Contract;

use Phil\ApiKeysBundle\Domain\Model\ApiToken;
use Phil\ApiKeysBundle\Domain\Token\TokenOwner;

/**
 * Every token of one owner, for their access and erasure requests. A port of its own, so that an application's
 * `ApiTokenRepository` written before it still works.
 */
interface OwnerTokens
{
    /**
     * The tokens of an owner, those revoked or expired included, the newest first.
     *
     * @return list<ApiToken>
     */
    public function allOf(TokenOwner $owner): array;

    /**
     * Deletes them all: none opens the API any more.
     */
    public function removeAllOf(TokenOwner $owner): void;
}
