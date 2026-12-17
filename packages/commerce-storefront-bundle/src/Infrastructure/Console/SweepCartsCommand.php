<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Console;

use Phil\CommerceStorefrontBundle\Application\CartSweeper;
use Phil\CommerceStorefrontBundle\Application\GuestDetailsRetention;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The storefront's housekeeping, to run every day from a cron or a Scheduler task: idle carts let go, then the
 * details of guests forgotten once their retention is over.
 */
#[AsCommand(name: 'phil:storefront:sweep', description: 'Lets idle carts go and forgets the details kept past their retention')]
final readonly class SweepCartsCommand
{
    public function __construct(
        private CartSweeper $carts,
        private GuestDetailsRetention $retention,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $carts = $this->carts->sweep();
        $details = $this->retention->forget();
        $io->success(\sprintf('%d idle carts let go, %d checkouts forgotten.', $carts, $details));

        return Command::SUCCESS;
    }
}
