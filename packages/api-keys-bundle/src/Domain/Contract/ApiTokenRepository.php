<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\ApiKeysBundle\Domain\Model\ApiToken;
use Phil\ApiKeysBundle\Domain\Token\TokenOwner;

/**
 * Where tokens are kept.
 */
interface ApiTokenRepository
{
    public function get(string $id): ?ApiToken;

    /**
     * Tokens of one owner — its type and its identifier — or of every owner, the newest first, those created at the
     * same instant by identifier.
     *
     * @param positive-int $limit
     *
     * @return list<ApiToken>
     */
    public function find(?TokenOwner $owner, int $limit): array;

    /**
     * The active tokens of one owner — neither revoked nor expired at that instant —, in the order of `find()`.
     *
     * @param positive-int $limit
     *
     * @return list<ApiToken>
     */
    public function active(TokenOwner $owner, DateTimeImmutable $now, int $limit): array;

    public function save(ApiToken ...$tokens): void;

    /**
     * Ends a token read from the store by `ApiToken::replace()` and saves its successor, both or neither. The token is
     * ended by one conditional write, made only while its row is not revoked and holds the expiry that was read: of two
     * rotations at the same moment, one alone saves a successor.
     *
     * @param non-negative-int $grace
     *
     * @return bool false, nothing written, when the token was rotated, revoked or removed since it was read
     */
    public function replace(ApiToken $token, ApiToken $successor, DateTimeImmutable $now, int $grace): bool;

    /**
     * Writes the last use of a token — its date and address — and nothing else, so that the request that used it
     * flushes none of the application's pending changes.
     */
    public function recordUse(ApiToken $token): void;

    /**
     * Removes the tokens that expired or were revoked before that instant.
     *
     * @return int how many were removed
     */
    public function purge(DateTimeImmutable $before): int;
}
