<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\Console;

use DateTimeImmutable;
use Phil\ContentTransfer\Action;
use Phil\ContentTransfer\Exception\ContentTransferExceptionInterface;
use Phil\ContentTransfer\RemainingLink;
use Phil\ContentTransfer\TransferPlan;
use Phil\ContentTransfer\TransferReport;
use Phil\ContentTransferBundle\Application\ContentTransfers;
use Phil\ContentTransferBundle\Application\Exception\ContentTransferBundleExceptionInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * `phil:content-transfer:import 01JD… --dry-run`: what the import of a package received would do, item by item, then,
 * without `--dry-run`, the import itself with the configured rules.
 */
#[AsCommand(name: self::NAME, description: 'Previews or imports a package of content received')]
final readonly class ImportCommand
{
    public const string NAME = 'phil:content-transfer:import';

    public function __construct(
        private ContentTransfers $transfers,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The identifier of the package received.')]
        string $receipt,
        #[Option(description: 'Show what the import would do, and write nothing.')]
        bool $dryRun = false,
    ): int {
        try {
            $newer = $this->transfers->newerExport($receipt);
            $outcome = $dryRun ? $this->transfers->preview($receipt) : $this->transfers->import($receipt);
        } catch (ContentTransferBundleExceptionInterface|ContentTransferExceptionInterface $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $this->show($io, $outcome);

        if ($newer instanceof DateTimeImmutable) {
            $io->warning(\sprintf('A package exported later, on %s, was already imported from the same site: this one may write older versions over it.', $newer->format(\DATE_ATOM)));
        }

        if ($dryRun) {
            $io->note(\sprintf('Nothing was written. Import: %s %s', self::NAME, $receipt));
        } else {
            $io->success('Imported.');
        }

        return Command::SUCCESS;
    }

    private function show(SymfonyStyle $io, TransferPlan|TransferReport $outcome): void
    {
        $rows = [];

        foreach (Action::cases() as $action) {
            $rows[] = [$action->value, $outcome->count($action)];
        }

        $io->table(['Action', 'Items'], $rows);

        $kept = $outcome->count(Action::Keep);

        if (0 < $kept) {
            $io->note(\sprintf('%d items are kept as they are; their links were not checked.', $kept));
        }

        if ([] !== $outcome->remainingLinks) {
            $io->warning('These links will still point to the source site:');
            $io->listing(array_map(static fn (RemainingLink $link): string => $link->in->key().' → '.$link->address, $outcome->remainingLinks));
        }
    }
}
