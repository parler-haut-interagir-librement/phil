<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\Console;

use Phil\ContentTransfer\Exception\ContentTransferExceptionInterface;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransferBundle\Application\Exception\ContentTransferBundleExceptionInterface;
use Phil\ContentTransferBundle\Application\PackagePuller;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * `phil:content-transfer:pull site-a page:42 page:43 --depth=2`: the package of these items, pulled from a configured
 * source site and kept until `phil:content-transfer:import` imports it.
 */
#[AsCommand(name: self::NAME, description: 'Pulls a package of content from a source site and keeps it until it is imported')]
final readonly class PullCommand
{
    public const string NAME = 'phil:content-transfer:pull';

    public function __construct(
        private PackagePuller $puller,
    ) {
    }

    /**
     * @param non-empty-list<string> $roots required by the console, so never empty
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The name of the source site, as configured.')]
        string $source,
        #[Argument(description: 'The items to export, as kind:id.')]
        array $roots,
        #[Option(description: 'How many levels of references the export follows.')]
        int $depth = 3,
    ): int {
        try {
            $receipt = $this->puller->pull($source, array_map(ItemRef::fromKey(...), $roots), $depth);
        } catch (ContentTransferBundleExceptionInterface|ContentTransferExceptionInterface $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Received %d items from "%s" as %s. Preview: %s %s --dry-run', $receipt->items, $receipt->origin, $receipt->id, ImportCommand::NAME, $receipt->id));

        return Command::SUCCESS;
    }
}
