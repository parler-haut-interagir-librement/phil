<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Console;

use Phil\IdentityProviderBundle\Application\Oidc\SigningKeys;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Encrypts under `secrets.kms_key` the private signing keys an earlier version kept in clear in the database: until then
 * they sign nothing. To run once after the upgrade; a second run finds nothing left.
 */
#[AsCommand(name: 'phil:identity-provider:seal-signing-keys', description: 'Encrypts the private signing keys kept in clear by an earlier version')]
final readonly class SealSigningKeysCommand
{
    public function __construct(
        private SigningKeys $keys,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('Signing keys encrypted: %d.', $this->keys->sealKeysKeptInClear()));

        return Command::SUCCESS;
    }
}
