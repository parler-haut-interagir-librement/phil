<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Contract;

use Phil\EditorialCalendarBundle\Domain\Model\FeedToken;

/**
 * Where the digests of the secret addresses are kept, one per account.
 */
interface FeedTokenRepository
{
    /**
     * Keeps the token in place of the one the account had.
     */
    public function replace(FeedToken $token): void;

    public function ofPerson(string $person): ?FeedToken;

    public function byDigest(string $digest): ?FeedToken;

    public function forget(string $person): void;
}
