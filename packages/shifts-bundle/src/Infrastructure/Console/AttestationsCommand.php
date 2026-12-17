<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Infrastructure\Console;

use Override;
use Phil\ShiftsBundle\Application\Attestations;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The daily run of the attestations: the notices of what expires soon, then the purge of what expired — the notices
 * first, so that nothing is deleted before its holder was told.
 */
#[AsCommand(name: 'phil:shifts:attestations', description: 'Notices the attestations and background checks that expire soon, and purges those expired')]
final class AttestationsCommand extends Command
{
    public function __construct(
        private readonly Attestations $attestations,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $noticed = \count($this->attestations->notify());
        $purged = $this->attestations->purge();
        new SymfonyStyle($input, $output)->success(\sprintf('%d noticed, %d purged.', $noticed, $purged));

        return Command::SUCCESS;
    }
}
