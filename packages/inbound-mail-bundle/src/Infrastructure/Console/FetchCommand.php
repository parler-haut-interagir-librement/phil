<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Console;

use Phil\InboundMailBundle\Application\Contract\MailboxInterface;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Domain\Exception\InboundMailExceptionInterface;
use Phil\InboundMailBundle\Domain\Exception\InvalidStoredMessage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Reads the unread messages of a mailbox, to run every few minutes: each is kept, marked read, then processed.
 *
 * A message is marked read once kept, before it is processed: one whose handler fails stays in the store, and
 * `phil:inbound-mail:replay --unprocessed` takes it again, instead of the next reading fetching it forever. A message
 * the store refuses — too large — is marked read too, and stays in the mailbox for a person to see.
 */
#[AsCommand(name: 'phil:inbound-mail:fetch', description: 'Reads the unread messages of the IMAP mailbox and processes them.')]
final class FetchCommand extends Command
{
    public const int MAX_LIMIT = 1000;

    public function __construct(
        private readonly MailboxInterface $mailbox,
        private readonly InboundMailReceiver $receiver,
        private readonly int $limit = 50,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, \sprintf('How many messages at most, up to %d; the configured limit by default.', self::MAX_LIMIT));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = $input->getOption('limit') ?? (string) $this->limit;
        $count = \is_string($limit) && 1 === preg_match('/^[1-9][0-9]{0,3}\z/', $limit) ? (int) $limit : 0;

        if (0 === $count || $count > self::MAX_LIMIT) {
            $output->writeln(\sprintf('<error>--limit is a number from 1 to %d.</error>', self::MAX_LIMIT));

            return self::INVALID;
        }

        $succeeded = true;

        try {
            foreach ($this->mailbox->unread($count) as $id => $raw) {
                $succeeded = $this->take((string) $id, $raw, $output) && $succeeded;
            }
        } catch (InboundMailExceptionInterface $inboundMailException) {
            $output->writeln(\sprintf('<error>The mailbox could not be read: %s</error>', $inboundMailException->getMessage()));

            return self::FAILURE;
        }

        return $succeeded ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return bool false when the message was refused or its processing failed
     */
    private function take(string $id, string $raw, OutputInterface $output): bool
    {
        try {
            $kept = $this->receiver->keep($raw);
        } catch (InvalidStoredMessage $invalidStoredMessage) {
            $this->mailbox->acknowledge($id);
            $output->writeln(\sprintf('<error>The message %s is refused: %s</error>', $id, $invalidStoredMessage->getMessage()));

            return false;
        }

        $this->mailbox->acknowledge($id);

        if ($kept->processed) {
            $output->writeln(\sprintf('%s duplicate', $kept->key), OutputInterface::VERBOSITY_VERBOSE);

            return true;
        }

        try {
            $receipt = $this->receiver->process($kept->key);
        } catch (Throwable $throwable) {
            $output->writeln(\sprintf('<error>%s failed, to replay: %s</error>', $kept->key, $throwable::class));

            return false;
        }

        $output->writeln(\sprintf('%s %s', $kept->key, $receipt->outcome->value), OutputInterface::VERBOSITY_VERBOSE);

        return true;
    }
}
