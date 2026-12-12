<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\Console;

use Phil\ContentTransfer\Exception\ContentTransferExceptionInterface;
use Phil\ContentTransfer\PackageJson;
use Phil\ContentTransferBundle\Application\ContentTransfers;
use Phil\ContentTransferBundle\Application\Exception\ContentTransferBundleExceptionInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * `phil:content-transfer:receive package.json --origin=site-a.example`: a package written to a file by the source
 * site, kept until `phil:content-transfer:import` imports it.
 */
#[AsCommand(name: self::NAME, description: 'Receives a package of content from a file and keeps it until it is imported')]
final readonly class ReceiveCommand
{
    public const string NAME = 'phil:content-transfer:receive';

    public function __construct(
        private ContentTransfers $transfers,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The file of the package.')]
        string $file,
        #[Option(description: 'The identifier of the site the package must come from.')]
        ?string $origin = null,
        #[Option(description: 'Accept base addresses on localhost, for development.')]
        bool $allowLocalhost = false,
    ): int {
        // One byte past the bound, so that the library tells a package too large from one just large enough.
        $json = is_file($file) && is_readable($file) ? file_get_contents($file, length: PackageJson::MAX_BYTES + 1) : false;

        if (false === $json) {
            $io->error(\sprintf('The file "%s" cannot be read.', $file));

            return Command::FAILURE;
        }

        try {
            $receipt = $this->transfers->receive($json, null, $origin, $allowLocalhost);
        } catch (ContentTransferBundleExceptionInterface|ContentTransferExceptionInterface $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Received %d items from "%s" as %s. Preview: %s %s --dry-run', $receipt->items, $receipt->origin, $receipt->id, ImportCommand::NAME, $receipt->id));

        return Command::SUCCESS;
    }
}
