<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Infrastructure\Console;

use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Exception\PreordersException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `phil:preorders:remind`: reminds the buyers of a release that it locks soon, batch after batch. Run it daily, by
 * cron or phil/scheduler-bundle: each buyer is reminded at most once per reminder interval.
 */
#[AsCommand(name: 'phil:preorders:remind', description: 'Reminds the buyers of a release that it locks soon')]
final readonly class RemindCommand
{
    public function __construct(
        private Preorders $preorders,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument(description: 'The key of the release.')]
        string $release,
        #[Option(description: 'How many pre-orders per batch, 1 to 1000.')]
        int $batch = Preorders::DEFAULT_BATCH,
    ): int {
        $count = 0;

        try {
            do {
                $reminded = $this->preorders->remind($release, $batch);
                $count += \count($reminded);
            } while ([] !== $reminded);
        } catch (PreordersException $preordersException) {
            $output->writeln(\sprintf('<error>%s</error>', OutputFormatter::escape($preordersException->getMessage())));

            return Command::FAILURE;
        }

        $output->writeln(\sprintf('Release "%s": %d buyers reminded.', OutputFormatter::escape($release), $count));

        return Command::SUCCESS;
    }
}
