<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Infrastructure\Console;

use Phil\AbandonedCartBundle\Application\AbandonedCarts;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `phil:abandoned-cart:sweep`: reminds once of each cart left untouched past the delay. A sweep started while another
 * runs leaves it the carts and succeeds. It writes counts only, never an address.
 */
#[AsCommand(name: 'phil:abandoned-cart:sweep', description: 'Reminds once of each cart left untouched past the delay')]
final readonly class SweepCommand
{
    public function __construct(
        private AbandonedCarts $carts,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'How many carts at most, 1 to 10 000.')]
        int $limit = 500,
    ): int {
        $result = $this->carts->sweep($this->clock->now(), $limit);

        if (!$result->ran) {
            $output->writeln('Another sweep is running.');

            return Command::SUCCESS;
        }

        $output->writeln(\sprintf('%d reminded, %d failed, %d no longer watched.', \count($result->sent), \count($result->failed), \count($result->ended)));

        return [] === $result->failed ? Command::SUCCESS : Command::FAILURE;
    }
}
