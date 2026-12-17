<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Console;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\DigitalDownloads\Doctrine\KeyMigration;
use Phil\DigitalDownloadsBundle\Application\Port\Recipients;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Moves the rights that phil/digital-downloads 0.1 kept under the address wholly in lowercase to the address the order
 * of phil/commerce-bundle was placed with, through the application's `Recipients`. A key two mailboxes share is refused
 * and listed, for a person to sort out; it ends in failure. Without `--force`, it only says what it would do.
 */
#[AsCommand(name: self::NAME, description: 'Moves the rights kept under an address in lowercase to the address of their order')]
final readonly class MigrateKeysCommand
{
    public const string NAME = 'phil:digital-downloads:migrate-keys';

    public function __construct(
        private KeyMigration $migration,
        private OrderRepository $orders,
        private Recipients $recipients,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Moves the rights; without it, the command only says what it would move.')]
        bool $force = false,
    ): int {
        $plan = $this->migration->plan(function (string $order): ?string {
            $placed = $this->orders->find($order);

            return $placed instanceof Order ? $this->recipients->of($order, $placed->customer())?->email : null;
        });

        if ([] !== $plan->unknown) {
            $io->note(\sprintf('%d orders give no address of their key, such as the free products: their rights stay where they are.', \count($plan->unknown)));
        }

        if ($plan->isRefused()) {
            $io->error('These keys are shared by two mailboxes or more: none of their rights is moved.');
            $io->listing(array_map(static fn (string $key, array $addresses): string => $key.': '.implode(', ', $addresses), array_keys($plan->shared), $plan->shared));
        }

        if (!$force) {
            $io->info(\sprintf('%d rights would move; run again with --force to move them.', \count($plan->moves)));
        } else {
            $io->success(\sprintf('%d rights moved.', $this->migration->apply($plan)));
        }

        return $plan->isRefused() ? Command::FAILURE : Command::SUCCESS;
    }
}
