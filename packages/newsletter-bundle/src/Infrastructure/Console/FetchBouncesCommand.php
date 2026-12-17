<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\Console;

use Phil\NewsletterBundle\Application\Handler\FetchBouncesHandler;
use Phil\NewsletterBundle\Application\Message\FetchBounces;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Reads the bounce mailbox now, as the schedule does every five minutes. Without `bounces.verp`, the configuration is
 * accepted but a warning says why no subscriber changes: a report of the mailbox acts only on the delivery its signed
 * return path names.
 */
#[AsCommand('phil:newsletter:fetch-bounces', 'Reads the bounce mailbox and applies its bounces')]
final readonly class FetchBouncesCommand
{
    public function __construct(
        private FetchBouncesHandler $handler,
        private bool $verp = true,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The messages read at most')] int $limit = 100): int
    {
        if (!$this->verp) {
            $io->warning('bounces.verp is off: the reports of the bounce mailbox name no signed delivery, change no subscriber and are set aside for review. Turn bounces.verp on with bounces.imap.');
        }

        $io->success(\sprintf('%d messages of the bounce mailbox were handled.', ($this->handler)(new FetchBounces($limit))));

        return Command::SUCCESS;
    }
}
