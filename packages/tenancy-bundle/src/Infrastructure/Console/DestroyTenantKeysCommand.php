<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Console;

use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantDataKeys;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Destroys the data keys of a tenant, which leaves the values of its encrypted columns unreadable. The command asks
 * for confirmation, and refuses to run without `--force` when it cannot ask.
 */
#[AsCommand(name: 'phil:tenancy:keys:destroy', description: 'Destroys the data keys of a tenant: the values of its encrypted columns can no longer be read')]
final readonly class DestroyTenantKeysCommand
{
    public function __construct(
        private TenantDataKeys $keys,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The reference of the tenant')]
        string $reference,
        #[Option(description: 'Destroys the keys without asking')]
        bool $force = false,
    ): int {
        $tenant = TenantId::fromString($reference);

        if (!$force && !$io->confirm(\sprintf('Destroy the data keys of the tenant "%s"? Its encrypted values can never be read again.', $tenant->value), false)) {
            $io->warning('Nothing was destroyed.');

            return Command::FAILURE;
        }

        $destroyed = $this->keys->destroy($tenant);
        $io->success(\sprintf('%d data key(s) of the tenant "%s" destroyed.', $destroyed, $tenant->value));

        return Command::SUCCESS;
    }
}
