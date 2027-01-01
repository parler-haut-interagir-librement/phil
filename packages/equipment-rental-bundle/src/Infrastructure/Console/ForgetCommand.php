<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Console;

use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\EquipmentRentalBundle\Application\RentalRetention;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Finishes the erasures that waited for a rental to be settled, then removes the rentals kept long enough; run it every
 * day.
 */
#[AsCommand(name: 'phil:equipment-rental:forget', description: 'Finishes the erasures that waited, and removes the rentals kept long enough')]
final readonly class ForgetCommand
{
    public function __construct(
        private HolderErasure $erasure,
        private RentalRetention $retention,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('Rentals that forgot their renter: %d. Rentals removed: %d.', $this->erasure->eraseWaiting(), $this->retention->forget()));

        return Command::SUCCESS;
    }
}
