<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Infrastructure\Console;

use Phil\PreordersBundle\Application\PreorderFailures;
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Exception\PreordersException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `phil:preorders:release`: brings a release out, asks for the notice of its buyers and bills their pre-orders batch
 * after batch, or, with `--cancel`, gives it up and cancels them; then tells again those billed, lapsed or cancelled that
 * the application did not confirm. Each pre-order is written with its deferred sale before the next. One that fails does
 * not stop the next ones: the command lists the failures and fails at the end. Run again then, or once the notice period
 * is over, it takes up what is left.
 */
#[AsCommand(name: 'phil:preorders:release', description: 'Brings a release out, tells its buyers and bills their pre-orders')]
final readonly class ReleaseCommand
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
        #[Option(description: 'Give the release up and cancel its open pre-orders instead.')]
        bool $cancel = false,
    ): int {
        $count = 0;
        $failures = new PreorderFailures();

        try {
            do {
                $done = $cancel ? $this->preorders->cancel($release, $batch, $failures) : $this->preorders->release($release, $batch, $failures);
                $count += \count($done);
            } while ([] !== $done);
        } catch (PreordersException $preordersException) {
            $output->writeln(\sprintf('<error>%s</error>', OutputFormatter::escape($preordersException->getMessage())));

            return Command::FAILURE;
        }

        $output->writeln(\sprintf($cancel ? 'Release "%s" given up: %d pre-orders cancelled or told again.' : 'Release "%s" out: %d pre-orders told, billed or lapsed.', OutputFormatter::escape($release), $count - \count($failures)));

        foreach ($failures->all() as $orderNumber => $failure) {
            $output->writeln(\sprintf('<error>Pre-order "%s" failed: %s</error>', OutputFormatter::escape((string) $orderNumber), OutputFormatter::escape($failure->getMessage())));
        }

        return 0 === \count($failures) ? Command::SUCCESS : Command::FAILURE;
    }
}
