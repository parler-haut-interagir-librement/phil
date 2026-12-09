<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Infrastructure\QuickOrder;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Fills the GTIN index from the products already stored: once after installing the quick order, and after the
 * configured attributes change.
 */
#[AsCommand(name: self::NAME, description: 'Rebuilds the GTIN index of the quick order from the products stored')]
final readonly class RebuildGtinIndexCommand
{
    public const string NAME = 'phil:commerce-catalog:rebuild-gtin-index';

    public function __construct(
        private DbalGtinIndex $index,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d products indexed by their GTIN.', $this->index->rebuild()));

        return Command::SUCCESS;
    }
}
