<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\AuthorizationCode;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\IssuedToken;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\UsedAssertion;

/**
 * The authorization codes and the tokens the provider issued, the families of tokens revoked, and the client assertions
 * already presented.
 */
interface GrantRepository
{
    public function code(string $id): ?AuthorizationCode;

    public function saveCode(AuthorizationCode $code): void;

    /**
     * Marks the code used, in one step, unless it already is: of two requests that read it unused at once, only one is
     * told it used it (RFC 6749, section 4.1.2).
     *
     * @return bool whether this call used the code
     */
    public function consumeCode(AuthorizationCode $code, DateTimeImmutable $now): bool;

    public function token(string $id): ?IssuedToken;

    /**
     * @return list<IssuedToken>
     */
    public function family(string $family): array;

    /**
     * @return list<IssuedToken> the tokens of an account not revoked, for a client or for all
     */
    public function activeFor(string $accountId, ?string $clientId = null): array;

    /**
     * @return list<IssuedToken> the tokens issued in a session, not revoked
     */
    public function forSession(string $sessionId): array;

    /**
     * @return list<IssuedToken> the tokens exchanged for the token, revoked or not
     */
    public function exchangedFor(string $tokenId): array;

    /**
     * Whether the token is revoked or gone, read from the store and not from an object read before.
     */
    public function isTokenRevoked(string $tokenId): bool;

    /**
     * What a client, or all of them, received from the account, or from another it acts for: every code, used or not,
     * since a used one may still be giving its tokens, and the tokens not revoked.
     *
     * @return list<AuthorizationCode|IssuedToken>
     */
    public function grantedBy(string $accountId, ?string $clientId = null): array;

    public function saveToken(IssuedToken ...$tokens): void;

    /**
     * Marks the family revoked, kept until the date, then revokes every token of it saved so far. The mark comes
     * first: a request that saves tokens in the family meanwhile finds it by `isFamilyRevoked()` once they are saved,
     * and revokes them, so that no token of a revoked family stays active, without a lock.
     */
    public function revokeFamily(string $family, DateTimeImmutable $now, DateTimeImmutable $keepUntil): void;

    /**
     * Whether the family was marked revoked, read after the tokens of a request are saved in it.
     */
    public function isFamilyRevoked(string $family): bool;

    /**
     * Marks the refresh token rotated, in one step, unless it already is rotated or revoked: of two requests that read
     * it active at once, only one is told it rotated it (RFC 9700, section 4.14).
     *
     * @return bool whether this call rotated the token
     */
    public function rotateToken(IssuedToken $token, DateTimeImmutable $now): bool;

    /**
     * Records the client assertion, in one step, unless it already is: of two requests that present it at once, only one
     * is told it recorded it (RFC 7523, section 3).
     *
     * @return bool whether this call recorded the assertion; false when it was presented before
     */
    public function useAssertion(UsedAssertion $assertion): bool;

    /**
     * Removes every code and token issued to the account, and those that name it among their actors, as its erasure
     * asks once their families are revoked; the marks of revoked families, which name no account, stay until they
     * expire.
     *
     * @return int the rows removed
     */
    public function forget(string $accountId): int;

    /**
     * Removes the codes, tokens, assertions and marks of revoked families expired before the date.
     *
     * @return int the rows removed
     */
    public function purge(DateTimeImmutable $before): int;
}
