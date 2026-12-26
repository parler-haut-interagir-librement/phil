<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\ApiKeysBundle\Application\Contract\ClientAddressAnonymizer;
use Phil\ApiKeysBundle\Application\Exception\InvalidCredentials;
use Phil\ApiKeysBundle\Application\Exception\TokenNotFound;
use Phil\ApiKeysBundle\Application\Exception\UnknownScope;
use Phil\ApiKeysBundle\Domain\Contract\ApiTokenRepository;
use Phil\ApiKeysBundle\Domain\Event\TokenCreated;
use Phil\ApiKeysBundle\Domain\Event\TokenLeaked;
use Phil\ApiKeysBundle\Domain\Event\TokenRevoked;
use Phil\ApiKeysBundle\Domain\Event\TokenUsed;
use Phil\ApiKeysBundle\Domain\Exception\InvalidTokenValue;
use Phil\ApiKeysBundle\Domain\Exception\MalformedToken;
use Phil\ApiKeysBundle\Domain\Model\ApiToken;
use Phil\ApiKeysBundle\Domain\Token\TokenFormat;
use Phil\ApiKeysBundle\Domain\Token\TokenOwner;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use SensitiveParameter;

/**
 * Creates, lists, revokes, rotates, purges and verifies access tokens, and revokes those reported leaked. A token acts
 * for a member — an owner given as a string is one — or for another owner type the configuration declares, such as an
 * organisation or an application, within the scopes that type may hold. The text of a token exists only in the
 * `IssuedToken` its creation returns; the store keeps a keyed hash. The events carry identifiers only and go out once
 * the change is saved.
 *
 * It keeps no state between calls: one instance serves every request of a worker.
 */
final readonly class ApiTokens
{
    /** How many tokens `revokeAll()` reads and saves at a time. */
    public const int REVOKE_ALL_BATCH = 500;

    /** The most active tokens `listing()` gives. */
    public const int LISTING_ACTIVE_LIMIT = 1_000;

    private OwnerTypes $owners;

    /**
     * @param positive-int     $defaultLifetime the days a token lasts when its creator gives no expiry
     * @param positive-int     $maxLifetime     the most days a token may last
     * @param non-negative-int $useThrottle     the seconds within which a second use of a token is not written
     */
    public function __construct(
        private ApiTokenRepository $tokens,
        private TokenFormat $format,
        private TokenHasher $hasher,
        private ScopeCatalogue $scopes,
        private ClockInterface $clock,
        private int $defaultLifetime = 90,
        private int $maxLifetime = 365,
        private int $useThrottle = 300,
        private ?EventDispatcherInterface $events = null,
        private ?ClientAddressAnonymizer $addresses = null,
        ?OwnerTypes $owners = null,
    ) {
        $this->owners = $owners ?? new OwnerTypes();
    }

    /**
     * A new token for an owner — a member by the stable identifier the API firewall loads them by, or a typed owner —,
     * under a name its owner recognises it by.
     *
     * @param array<array-key, string> $scopes
     * @param DateTimeImmutable|null   $expiresAt null for the default lifetime
     *
     * @throws UnknownScope      when a scope is not declared
     * @throws InvalidTokenValue when the owner or the name is out of shape, a member is named by an e-mail address, the
     *                           owner type is not declared or may not hold a scope, or the expiry is not in the future
     *                           within the longest lifetime
     */
    public function create(TokenOwner|string $owner, string $name, array $scopes, ?DateTimeImmutable $expiresAt = null): IssuedToken
    {
        $owner = TokenOwner::of($owner);
        $scopes = $this->scopes->select($scopes);
        $this->owners->check($owner, $scopes);
        $now = $this->clock->now();
        $longest = $now->modify(\sprintf('+%d days', $this->maxLifetime));
        $expiresAt ??= $now->modify(\sprintf('+%d days', $this->defaultLifetime));

        if ($expiresAt > $longest) {
            throw InvalidTokenValue::because(\sprintf('A token lasts at most %d days.', $this->maxLifetime));
        }

        return $this->issue($owner, $name, $scopes, $now, $expiresAt);
    }

    /**
     * The tokens of one owner, or of every owner, the newest first.
     *
     * @param positive-int $limit
     *
     * @return list<ApiToken>
     *
     * @throws InvalidTokenValue when the owner is out of shape
     */
    public function find(TokenOwner|string|null $owner = null, int $limit = 100): array
    {
        return $this->tokens->find(null === $owner ? null : TokenOwner::of($owner), $limit);
    }

    /**
     * The tokens of an owner for a page that revokes them: every active one, up to `LISTING_ACTIVE_LIMIT`, completed up
     * to `$limit` with the newest of those revoked or expired, so that these never push an active token out.
     *
     * @param positive-int $limit
     *
     * @throws InvalidTokenValue when the owner is out of shape
     */
    public function listing(TokenOwner|string $owner, int $limit = 100): TokenListing
    {
        $owner = TokenOwner::of($owner);
        $newest = $this->tokens->find($owner, $limit + 1);

        if (\count($newest) <= $limit) {
            return new TokenListing($newest, false);
        }

        $now = $this->clock->now();
        $active = $this->tokens->active($owner, $now, self::LISTING_ACTIVE_LIMIT);
        $ended = array_filter($newest, static fn (ApiToken $token): bool => !$token->isActiveAt($now));
        $tokens = [...$active, ...\array_slice($ended, 0, max(0, $limit - \count($active)))];
        usort($tokens, static fn (ApiToken $a, ApiToken $b): int => [$b->createdAt(), $a->id()] <=> [$a->createdAt(), $b->id()]);

        return new TokenListing($tokens, true);
    }

    /**
     * @param TokenOwner|string|null $owner the owner the token must belong to, a string for a member; null for any
     *
     * @throws TokenNotFound     when there is no such token, or it is another owner's
     * @throws InvalidTokenValue when the owner is out of shape
     */
    public function get(string $id, TokenOwner|string|null $owner = null): ApiToken
    {
        $token = $this->tokens->get($id);

        if (!$token instanceof ApiToken || (null !== $owner && !$token->belongsTo(TokenOwner::of($owner)))) {
            throw TokenNotFound::withId($id);
        }

        return $token;
    }

    /**
     * Revokes a token at once; revoking it again changes nothing and announces nothing.
     *
     * @throws TokenNotFound     when there is no such token, or it is another owner's
     * @throws InvalidTokenValue when the owner is out of shape
     */
    public function revoke(string $id, TokenOwner|string|null $owner = null): ApiToken
    {
        $token = $this->get($id, $owner);

        if ($token->revoke($this->clock->now())) {
            $this->tokens->save($token);
            $this->events?->dispatch(new TokenRevoked($token->id()));
        }

        return $token;
    }

    /**
     * Revokes at once every active token of an owner — an organisation that closes, an application that is
     * uninstalled, a member who leaves or whose identifier changes —, each announced by `TokenRevoked`.
     *
     * @return int how many were revoked
     *
     * @throws InvalidTokenValue when the owner is out of shape
     */
    public function revokeAll(TokenOwner|string $owner): int
    {
        $owner = TokenOwner::of($owner);
        $now = $this->clock->now();
        $count = 0;

        while ([] !== $revoked = array_filter(
            $this->tokens->active($owner, $now, self::REVOKE_ALL_BATCH),
            static fn (ApiToken $token): bool => $token->revoke($now),
        )) {
            $this->tokens->save(...$revoked);

            foreach ($revoked as $token) {
                $this->events?->dispatch(new TokenRevoked($token->id()));
            }

            $count += \count($revoked);
        }

        return $count;
    }

    /**
     * A successor with the same owner, name and scopes, lasting as long as the token did, within the longest
     * lifetime. The token is revoked at once, or keeps working for `$grace` seconds while the client switches. Of two
     * rotations of a token at the same moment, one alone gives a successor. A successor meets the rules of `create()`:
     * a token whose owner or scopes the configuration no longer allows is left as it is.
     *
     * @param non-negative-int $grace
     *
     * @throws TokenNotFound     when there is no such token, or it is another owner's
     * @throws InvalidTokenValue when the token is revoked or expired, was rotated or revoked at the same moment, holds
     *                           a scope no longer declared or allowed to its owner type, belongs to a member named by an
     *                           e-mail address, or the owner is out of shape
     */
    public function rotate(string $id, TokenOwner|string|null $owner = null, int $grace = 0): IssuedToken
    {
        $token = $this->get($id, $owner);
        $now = $this->clock->now();

        if (!$token->isActiveAt($now)) {
            throw InvalidTokenValue::because('A revoked or expired token is not rotated: create another one.');
        }

        try {
            $scopes = $this->scopes->select($token->scopes());
        } catch (UnknownScope) {
            throw InvalidTokenValue::because('The token holds a scope that is no longer declared: create another one.');
        }

        $this->owners->check($token->tokenOwner(), $scopes);

        $lifetime = min($token->expiresAt()->getTimestamp() - $token->createdAt()->getTimestamp(), $this->maxLifetime * 86_400);
        $successor = $this->draw($token->tokenOwner(), $token->name(), $scopes, $now, $now->add(new DateInterval(\sprintf('PT%dS', $lifetime))));

        if (!$this->tokens->replace($token, $successor->token, $now, $grace)) {
            throw InvalidTokenValue::because('The token was rotated or revoked at the same moment: this rotation gives no successor.');
        }

        $this->events?->dispatch(new TokenCreated($successor->token->id()));

        if (0 === $grace) {
            $this->events?->dispatch(new TokenRevoked($token->id()));
        }

        return $successor;
    }

    /**
     * Removes the tokens that expired or were revoked more than `$retention` days ago.
     *
     * @param non-negative-int $retention
     *
     * @return int how many were removed
     */
    public function purge(int $retention): int
    {
        return $this->tokens->purge($this->clock->now()->modify(\sprintf('-%d days', $retention)));
    }

    /**
     * The token a client presents, checked: its shape and checksum offline, then its row, its secret against the
     * keyed hash in constant time, its revocation and its expiry. The use is written at most once per throttle
     * interval, with the client's address anonymized when an anonymizer is configured.
     *
     * @throws InvalidCredentials when the token opens nothing
     */
    public function verify(#[SensitiveParameter] string $presented, ?string $clientAddress = null): ApiToken
    {
        try {
            $parsed = $this->format->parse($presented);
        } catch (MalformedToken $malformedToken) {
            throw InvalidCredentials::because(CredentialFailure::Malformed, $malformedToken);
        }

        $token = $this->tokens->get($parsed->id);

        // An unknown identifier costs the same hash as a known one.
        if (!$this->hasher->matches($token?->secretHash() ?? '', $parsed->id, $parsed->secret) || !$token instanceof ApiToken) {
            throw InvalidCredentials::because(CredentialFailure::Unknown);
        }

        $now = $this->clock->now();

        if ($token->isRevoked()) {
            throw InvalidCredentials::because(CredentialFailure::Revoked);
        }

        if ($token->hasExpiredAt($now)) {
            throw InvalidCredentials::because(CredentialFailure::Expired);
        }

        if ($token->isUseDue($now, $this->useThrottle)) {
            $token->recordUse($now, null === $clientAddress ? null : $this->addresses?->anonymize($clientAddress));
            $this->tokens->recordUse($token);
            $this->events?->dispatch(new TokenUsed($token->id()));
        }

        return $token;
    }

    /**
     * A token found where it should not be — published in a repository and reported by a secret scanner —: revoked at
     * once when the text is a token of this application, whatever its state, and announced by `TokenRevoked` then
     * `TokenLeaked` when this revokes it. The text is checked as `verify()` checks it, its use is not recorded.
     *
     * @return ApiToken|null the token the text opens, now revoked; null when the text is not a token of this
     *                       application
     */
    public function revokeLeaked(#[SensitiveParameter] string $presented): ?ApiToken
    {
        try {
            $parsed = $this->format->parse($presented);
        } catch (MalformedToken) {
            return null;
        }

        $token = $this->tokens->get($parsed->id);

        if (!$this->hasher->matches($token?->secretHash() ?? '', $parsed->id, $parsed->secret) || !$token instanceof ApiToken) {
            return null;
        }

        if ($token->revoke($this->clock->now())) {
            $this->tokens->save($token);
            $this->events?->dispatch(new TokenRevoked($token->id()));
            $this->events?->dispatch(new TokenLeaked($token->id()));
        }

        return $token;
    }

    /**
     * @param list<string> $scopes
     */
    private function issue(TokenOwner $owner, string $name, array $scopes, DateTimeImmutable $now, DateTimeImmutable $expiresAt): IssuedToken
    {
        $issued = $this->draw($owner, $name, $scopes, $now, $expiresAt);
        $this->tokens->save($issued->token);
        $this->events?->dispatch(new TokenCreated($issued->token->id()));

        return $issued;
    }

    /**
     * A token with a new identifier and secret, not saved.
     *
     * @param list<string> $scopes
     */
    private function draw(TokenOwner $owner, string $name, array $scopes, DateTimeImmutable $now, DateTimeImmutable $expiresAt): IssuedToken
    {
        $id = $this->format->newId();
        $secret = $this->format->newSecret();

        return new IssuedToken(
            ApiToken::issue($id, $owner, $name, $scopes, $this->hasher->hash($id, $secret), $now, $expiresAt),
            $this->format->format($id, $secret),
        );
    }
}
