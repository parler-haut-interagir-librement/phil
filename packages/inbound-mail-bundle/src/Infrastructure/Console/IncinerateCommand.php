<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Console;

use DateInterval;
use Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Removes the raw messages received longer ago than the retention, to run every day.
 */
#[AsCommand(name: 'phil:inbound-mail:incinerate', description: 'Removes the raw messages older than the retention.')]
final class IncinerateCommand extends Command
{
    public function __construct(
        private readonly RawMessageStoreInterface $store,
        private readonly ClockInterface $clock,
        private readonly DateInterval $retention,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $removed = $this->store->incinerate($this->clock->now()->sub($this->retention));
        $output->writeln(\sprintf('%d raw message(s) incinerated.', $removed));

        return self::SUCCESS;
    }
}
