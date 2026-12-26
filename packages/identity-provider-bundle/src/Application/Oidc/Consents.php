<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Oidc;

use Phil\IdentityProviderBundle\Domain\Contract\ClientRepository;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\Client;

/**
 * Whether the consent a code or a token was given under still covers it: the one of the account, and the one of the
 * person who signed in for it, the last of the actors. A first-party client asks for none.
 */
final readonly class Consents
{
    public function __construct(
        private ClientRepository $clients,
    ) {
    }

    /**
     * @param list<string> $actors the nearest first
     * @param list<string> $scopes
     */
    public function hold(Client $client, string $accountId, array $actors, array $scopes): bool
    {
        return $client->isFirstParty() || array_all(
            [$accountId, ...\array_slice($actors, -1)],
            fn (string $id): bool => true === $this->clients->consent($id, $client->id())?->covers($scopes),
        );
    }
}
