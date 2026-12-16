<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Console;

use DateInterval;
use Exception;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Processes kept messages again: those named by their keys, once a handler is fixed, or with `--unprocessed` those kept
 * longer ago than `--older-than` and never processed — a worker stopped, a handler failed while the input had already
 * answered —, oldest first. A message that fails again is reported and the others go on.
 */
#[AsCommand(name: 'phil:inbound-mail:replay', description: 'Processes kept messages again, by key or those never processed.')]
final class ReplayCommand extends Command
{
    public const int MAX_LIMIT = 1000;

    public function __construct(
        private readonly InboundMailReceiver $receiver,
        private readonly RawMessageStoreInterface $store,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('keys', InputArgument::IS_ARRAY, 'The keys of the messages to process again.')
            ->addOption('unprocessed', null, InputOption::VALUE_NONE, 'Processes the messages never processed, instead of keys.')
            ->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'With --unprocessed, how long ago they were kept, an ISO 8601 duration: a younger one may be in a worker still.', 'PT15M')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, \sprintf('With --unprocessed, how many at most, up to %d.', self::MAX_LIMIT), '100');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var list<string> $keys */
        $keys = $input->getArgument('keys');

        if (true === $input->getOption('unprocessed')) {
            if ([] !== $keys) {
                $output->writeln('<error>Give keys or --unprocessed, not both.</error>');

                return self::INVALID;
            }

            $keys = $this->unprocessed($input->getOption('older-than'), $input->getOption('limit'));

            if (null === $keys) {
                $output->writeln(\sprintf('<error>--older-than is an ISO 8601 duration and --limit a number from 1 to %d.</error>', self::MAX_LIMIT));

                return self::INVALID;
            }
        }

        $succeeded = true;

        foreach ($keys as $key) {
            try {
                $receipt = $this->receiver->process($key);
                $output->writeln(\sprintf('%s %s', $key, $receipt->outcome->value));
            } catch (Throwable $exception) {
                $succeeded = false;
                $output->writeln(\sprintf('<error>%s failed: %s</error>', $key, $exception::class));
            }
        }

        return $succeeded ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return list<string>|null
     */
    private function unprocessed(mixed $olderThan, mixed $limit): ?array
    {
        $count = \is_string($limit) && 1 === preg_match('/^[1-9][0-9]{0,3}\z/', $limit) ? (int) $limit : 0;

        if (!\is_string($olderThan) || 0 === $count || $count > self::MAX_LIMIT) {
            return null;
        }

        try {
            $interval = new DateInterval($olderThan);
        } catch (Exception) {
            return null;
        }

        return $this->store->unprocessed($this->clock->now()->sub($interval), $count);
    }
}
