<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Console;

use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Domain\Exception\InvalidStoredMessage;
use Phil\InboundMailBundle\Domain\Outcome;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Receives one raw message on its standard input, as a mail server's pipe delivers it (Postfix `pipe`, Exim `pipe`,
 * a `.forward` or `.qmail` file), with its envelope recipients as options.
 *
 * Its exit code speaks to the mail server in the codes of `sysexits.h`: 0 once the message is kept and screened —
 * rejected included, so that no bounce goes back to a forged sender —, 67 (no such user) when no route takes it, 65
 * when the message is too large or a recipient is not an address, 75 (try again later) when the store or the handler
 * fails.
 */
#[AsCommand(name: 'phil:inbound-mail:receive', description: 'Receives one raw message on the standard input.')]
final class ReceiveCommand extends Command
{
    public const int EX_DATAERR = 65;

    public const int EX_NOUSER = 67;

    public const int EX_TEMPFAIL = 75;

    /**
     * @param resource|null $stdin the standard input; null for the input's own stream, or else STDIN
     */
    public function __construct(
        private readonly InboundMailReceiver $receiver,
        private readonly int $maxBytes,
        private readonly mixed $stdin = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('recipient', 'r', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'An envelope recipient, as the mail server gives it (Postfix: ${recipient}); the addressees of the message when none is given.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $stream = $this->stdin ?? ($input instanceof StreamableInputInterface ? $input->getStream() : null) ?? \STDIN;
        $raw = stream_get_contents($stream, $this->maxBytes + 1);

        if (false === $raw || \strlen($raw) > $this->maxBytes) {
            $output->writeln(\sprintf('<error>The message is larger than the %d bytes kept.</error>', $this->maxBytes));

            return self::EX_DATAERR;
        }

        /** @var list<string> $recipients */
        $recipients = $input->getOption('recipient');

        try {
            $receipt = $this->receiver->receive($raw, $recipients);
        } catch (InvalidStoredMessage $exception) {
            $output->writeln(\sprintf('<error>%s</error>', $exception->getMessage()));

            return self::EX_DATAERR;
        } catch (Throwable $exception) {
            $output->writeln(\sprintf('<error>The message could not be processed; the mail server will try again: %s</error>', $exception::class));

            return self::EX_TEMPFAIL;
        }

        $output->writeln(\sprintf('%s %s', $receipt->outcome->value, $receipt->key), OutputInterface::VERBOSITY_VERBOSE);

        return Outcome::Unrouted === $receipt->outcome ? self::EX_NOUSER : self::SUCCESS;
    }
}
