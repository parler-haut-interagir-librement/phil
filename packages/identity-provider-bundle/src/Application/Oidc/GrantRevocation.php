<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Oidc;

use DateInterval;
use DateTimeImmutable;
use Phil\IdentityProviderBundle\Domain\Contract\GrantRepository;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\IssuedToken;

/**
 * Revokes what an account granted, whole families at a time: the mark of a family also stops a code not exchanged yet
 * and a refresh under way, which revoking the tokens one by one would miss.
 */
final readonly class GrantRevocation
{
    public function __construct(
        private GrantRepository $grants,
        private ProviderSettings $settings,
    ) {
    }

    /**
     * Revokes every code and token about the account, or that names it among its actors, given to the client or to all.
     *
     * A token the client exchanged from one of another client is revoked with those exchanged from it, not with its
     * family: the family is the other client's.
     */
    public function revokeAll(string $accountId, DateTimeImmutable $now, ?string $clientId = null): void
    {
        $families = [];

        foreach ($this->grants->grantedBy($accountId, $clientId) as $grant) {
            if (null !== $clientId && $grant instanceof IssuedToken && null !== $grant->parentId()) {
                $this->revokeToken($grant, $now);
            } else {
                $families[$grant->family()] = $grant->family();
            }
        }

        foreach ($families as $family) {
            $this->revokeFamily($family, $now);
        }
    }

    /**
     * Revokes the token and those exchanged from it, at any depth.
     */
    public function revokeToken(IssuedToken $token, DateTimeImmutable $now): void
    {
        $token->revoke($now);
        $this->grants->saveToken($token);

        foreach ($this->grants->exchangedFor($token->id()) as $exchanged) {
            $this->revokeToken($exchanged, $now);
        }
    }

    /**
     * Revokes the family, its mark kept as long as a token issued now could live.
     */
    public function revokeFamily(string $family, DateTimeImmutable $now): void
    {
        $this->grants->revokeFamily($family, $now, $now->add(new DateInterval(\sprintf('PT%dS', max($this->settings->refreshTokenLifetime, $this->settings->accessTokenLifetime)))));
    }
}
