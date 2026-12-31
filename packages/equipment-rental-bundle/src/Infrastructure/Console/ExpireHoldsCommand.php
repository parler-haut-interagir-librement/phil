<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Console;

use Phil\EquipmentRental\RentalDesk;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Marks the holds past their time as expired; run it every five minutes. Their pieces are free already: this sends the
 * events and closes the rentals.
 */
#[AsCommand(name: 'phil:equipment-rental:expire-holds', description: 'Marks the holds past their time as expired')]
final readonly class ExpireHoldsCommand
{
    public function __construct(
        private RentalDesk $desk,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('Holds expired: %d.', $this->desk->expireHolds()));

        return Command::SUCCESS;
    }
}
