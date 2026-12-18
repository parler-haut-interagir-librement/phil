<?php

declare(strict_types=1);

namespace Phil\OutboxBundle\Infrastructure\Console;

use DateTimeInterface;
use Phil\Outbox\Exception\InvalidRecord;
use Phil\Outbox\Housekeeping;
use Phil\Outbox\OutboxRecord;
use Phil\Outbox\RecordId;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists the dead records, the oldest first, with the count of the records by state; or shows one of them, its payload
 * and its last error included. With --format=json, the list only: the counts and, for each dead record, its identifier,
 * its type, its attempts and since when it is dead — never its payload, its keys or its error, which may hold personal
 * data.
 */
#[AsCommand(name: 'phil:outbox:dead:show', description: 'Lists the dead records of the outbox, or shows one of them')]
final readonly class DeadShowCommand
{
    public function __construct(
        private Housekeeping $housekeeping,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The identifier of a record to show')]
        ?string $id = null,
        #[Option('The most records to list')]
        int $limit = 50,
        #[Option('The records to skip, the oldest first')]
        int $offset = 0,
        #[Option('txt, or json: the counts and the dead records, without payload, keys or error')]
        string $format = 'txt',
    ): int {
        if ('json' === $format) {
            if (null !== $id) {
                $io->error('--format=json lists the dead records; it never shows one, whose payload may hold personal data.');

                return Command::FAILURE;
            }

            return $this->json($io, max(1, $limit), max(0, $offset));
        }

        if (null !== $id) {
            return $this->show($io, $id);
        }

        $counts = $this->housekeeping->counts();
        $io->writeln(\sprintf('%d pending, %d delivered, %d skipped, %d dead.', $counts['pending'], $counts['delivered'], $counts['skipped'], $counts['dead']));
        $dead = $this->housekeeping->dead(max(1, $limit), max(0, $offset));

        if ([] === $dead) {
            $io->success('No dead record.');

            return Command::SUCCESS;
        }

        $io->table(['Identifier', 'Type', 'Ordering key', 'Attempts', 'Dead since', 'Last error'], array_map(static fn (OutboxRecord $record): array => [
            $record->id->value,
            $record->type,
            $record->orderingKey ?? '',
            \sprintf('%d', $record->attempts),
            $record->settledAt?->format('Y-m-d H:i:s') ?? '',
            mb_strimwidth($record->lastError ?? '', 0, 80, '…'),
        ], $dead));

        return Command::SUCCESS;
    }

    private function json(SymfonyStyle $io, int $limit, int $offset): int
    {
        $io->writeln(json_encode([
            'counts' => $this->housekeeping->counts(),
            'dead' => array_map(static fn (OutboxRecord $record): array => [
                'id' => $record->id->value,
                'type' => $record->type,
                'attempts' => $record->attempts,
                'dead_since' => $record->settledAt?->format(DateTimeInterface::ATOM),
            ], $this->housekeeping->dead($limit, $offset)),
        ], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    private function show(SymfonyStyle $io, string $id): int
    {
        try {
            $record = $this->housekeeping->find(RecordId::fromString($id));
        } catch (InvalidRecord $invalidRecord) {
            $io->error($invalidRecord->getMessage());

            return Command::FAILURE;
        }

        if (!$record instanceof OutboxRecord) {
            $io->error(\sprintf('No record %s.', $id));

            return Command::FAILURE;
        }

        $io->definitionList(
            ['Identifier' => $record->id->value],
            ['Type' => $record->type],
            ['State' => $record->state->value],
            ['Payload' => $record->payloadJson],
            ['Ordering key' => $record->orderingKey ?? ''],
            ['Idempotency key' => $record->idempotencyKey ?? ''],
            ['Occurred at' => $record->occurredAt->format('Y-m-d H:i:s')],
            ['Attempts' => \sprintf('%d', $record->attempts)],
            ['Settled at' => $record->settledAt?->format('Y-m-d H:i:s') ?? ''],
            ['Last error' => $record->lastError ?? ''],
        );

        return Command::SUCCESS;
    }
}
