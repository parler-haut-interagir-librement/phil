<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Console;

use Phil\IdentityProviderBundle\Application\SecondFactors;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Encrypts under `secrets.kms_key` the TOTP secrets an earlier version kept in clear: until then they open no code. To
 * run once after the upgrade; a second run finds nothing left.
 */
#[AsCommand(name: 'phil:identity-provider:seal-totp-secrets', description: 'Encrypts the TOTP secrets kept in clear by an earlier version')]
final readonly class SealTotpSecretsCommand
{
    public function __construct(
        private SecondFactors $factors,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('TOTP secrets encrypted: %d.', $this->factors->sealSecretsKeptInClear()));

        return Command::SUCCESS;
    }
}
