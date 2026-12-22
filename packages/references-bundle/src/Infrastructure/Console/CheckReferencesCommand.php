<?php

declare(strict_types=1);

namespace Phil\ReferencesBundle\Infrastructure\Console;

use Override;
use Phil\ReferencesBundle\Application\References;
use Phil\ReferencesBundle\Domain\Enum\ReferenceStrength;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:references:check.
 *
 * Lists the links that point to resources that are gone, and fails while a strong one does: a weak link to a deleted
 * resource is allowed, and only reported.
 */
#[AsCommand(name: 'phil:references:check', description: 'Lists the links to resources that are gone')]
final class CheckReferencesCommand extends Command
{
    public function __construct(
        private readonly References $references,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $broken = $this->references->broken();

        $status = Command::SUCCESS;

        foreach ($broken as $usage) {
            $weak = ReferenceStrength::Weak === $usage->strength;
            $output->writeln(\sprintf('%s (%s) → %s, gone%s', $usage->source->toString(), $usage->field, $usage->target->toString(), $weak ? ' (weak)' : ''));

            if (!$weak) {
                $status = Command::FAILURE;
            }
        }

        if ([] === $broken) {
            $output->writeln('No broken link.');
        }

        return $status;
    }
}
