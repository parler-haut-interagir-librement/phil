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
 * `phil:abandoned-cart:purge`: deletes the carts ended without a reminder and those reminded past the retention, then
 * the consent histories withdrawn longer ago than the prescription. It writes counts only, never an address.
 */
#[AsCommand(name: 'phil:abandoned-cart:purge', description: 'Deletes the watched carts and the consent histories no longer needed')]
final readonly class PurgeCommand
{
    public function __construct(
        private AbandonedCarts $carts,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'How many carts, then how many consent histories, at most: 1 to 10 000.')]
        int $limit = 1_000,
    ): int {
        $now = $this->clock->now();
        $carts = \count($this->carts->purge($now, $limit));
        $output->writeln(\sprintf('%d carts deleted, %d consent histories deleted.', $carts, $this->carts->purgeConsents($now, $limit)));

        return Command::SUCCESS;
    }
}
