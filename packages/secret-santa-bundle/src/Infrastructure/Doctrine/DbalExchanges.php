<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\SecretSantaBundle\Domain\Contract\ExchangeRepository;
use Phil\SecretSantaBundle\Domain\Exchange\Delivery;
use Phil\SecretSantaBundle\Domain\Exchange\Exchange;
use Phil\SecretSantaBundle\Domain\Exchange\Question;

/**
 * The exchanges in the tables of `SecretSantaTables`, through DBAL. A draw, the number of a
 * question and an answer are written only where none is yet, in the same statement, so that two requests at once cannot
 * both succeed.
 */
final readonly class DbalExchanges implements ExchangeRepository
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function add(Exchange $exchange): bool
    {
        try {
            $this->connection->transactional(static function (Connection $connection) use ($exchange): void {
                $connection->insert(SecretSantaTables::EXCHANGE, [
                    'id' => $exchange->id,
                    'organizer' => $exchange->organizer,
                    'delivery' => $exchange->delivery->value,
                    'addresses_from' => $exchange->addressesFrom,
                ], ['addresses_from' => Types::DATETIME_UTC_IMMUTABLE]);

                foreach ($exchange->participants as $participant) {
                    $connection->insert(SecretSantaTables::PARTICIPANT, ['exchange' => $exchange->id, 'participant' => $participant]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    #[Override]
    public function find(string $id): ?Exchange
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.SecretSantaTables::EXCHANGE.' WHERE id = ?', [$id]);

        if (false === $row) {
            return null;
        }

        $participants = $this->connection->fetchFirstColumn('SELECT participant FROM '.SecretSantaTables::PARTICIPANT.' WHERE exchange = ?', [$id]);
        $addressesFrom = $this->connection->convertToPHPValue($row['addresses_from'], Types::DATETIME_UTC_IMMUTABLE);

        return new Exchange(
            $this->string($row['id']),
            $this->string($row['organizer']),
            $participants,
            Delivery::from($this->string($row['delivery'])),
            $addressesFrom instanceof DateTimeImmutable ? $addressesFrom : null,
            null === $row['draw'] ? null : $this->string($row['draw']),
        );
    }

    #[Override]
    public function involving(string $person): array
    {
        $exchanges = [];

        foreach ($this->connection->fetchFirstColumn(
            'SELECT id FROM '.SecretSantaTables::EXCHANGE.' WHERE organizer = ? UNION SELECT exchange FROM '.SecretSantaTables::PARTICIPANT.' WHERE participant = ?',
            [$person, $person],
        ) as $id) {
            $id = $this->string($id);
            $exchange = $this->find($id);

            if ($exchange instanceof Exchange) {
                $exchanges[$id] = $exchange;
            }
        }

        ksort($exchanges, \SORT_STRING);

        return array_values($exchanges);
    }

    #[Override]
    public function recordDraw(string $exchange, string $sealedDraw): bool
    {
        return 1 === $this->connection->executeStatement(
            'UPDATE '.SecretSantaTables::EXCHANGE.' SET draw = ? WHERE id = ? AND draw IS NULL',
            [$sealedDraw, $exchange],
        );
    }

    #[Override]
    public function saveAddress(string $exchange, string $participant, string $sealedAddress): void
    {
        $this->connection->update(SecretSantaTables::PARTICIPANT, ['address' => $sealedAddress], ['exchange' => $exchange, 'participant' => $participant]);
    }

    #[Override]
    public function address(string $exchange, string $participant): ?string
    {
        $address = $this->connection->fetchOne('SELECT address FROM '.SecretSantaTables::PARTICIPANT.' WHERE exchange = ? AND participant = ?', [$exchange, $participant]);

        return \is_string($address) ? $address : null;
    }

    #[Override]
    public function removeAddress(string $exchange, string $participant): void
    {
        $this->connection->update(SecretSantaTables::PARTICIPANT, ['address' => null], ['exchange' => $exchange, 'participant' => $participant]);
    }

    #[Override]
    public function participantsWithAddress(string $exchange): array
    {
        $participants = [];

        foreach ($this->connection->fetchFirstColumn('SELECT participant FROM '.SecretSantaTables::PARTICIPANT.' WHERE exchange = ? AND address IS NOT NULL', [$exchange]) as $participant) {
            $participants[] = $this->string($participant);
        }

        return $participants;
    }

    #[Override]
    public function addQuestion(Question $question): bool
    {
        try {
            $this->connection->insert(SecretSantaTables::QUESTION, [
                'exchange' => $question->exchange,
                'id' => $question->id,
                'giver' => $question->giver,
                'seq' => $question->number,
                'question' => $question->sealedText,
                'answer' => $question->sealedAnswer,
                'asked_at' => $question->askedAt,
            ], ['asked_at' => Types::DATETIME_UTC_IMMUTABLE]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    #[Override]
    public function question(string $exchange, string $id): ?Question
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.SecretSantaTables::QUESTION.' WHERE exchange = ? AND id = ?', [$exchange, $id]);

        return false === $row ? null : $this->toQuestion($row);
    }

    #[Override]
    public function questionsFrom(string $exchange, string $giver): array
    {
        return array_map(
            $this->toQuestion(...),
            $this->connection->fetchAllAssociative('SELECT * FROM '.SecretSantaTables::QUESTION.' WHERE exchange = ? AND giver = ? ORDER BY seq', [$exchange, $giver]),
        );
    }

    #[Override]
    public function recordAnswer(string $exchange, string $id, string $sealedAnswer): bool
    {
        return 1 === $this->connection->executeStatement(
            'UPDATE '.SecretSantaTables::QUESTION.' SET answer = ? WHERE exchange = ? AND id = ? AND answer IS NULL',
            [$sealedAnswer, $exchange, $id],
        );
    }

    #[Override]
    public function removeQuestionsFrom(string $exchange, string $giver): void
    {
        $this->connection->delete(SecretSantaTables::QUESTION, ['exchange' => $exchange, 'giver' => $giver]);
    }

    #[Override]
    public function removeAnswersTo(string $exchange, string $giver): void
    {
        $this->connection->update(SecretSantaTables::QUESTION, ['answer' => null], ['exchange' => $exchange, 'giver' => $giver]);
    }

    #[Override]
    public function remove(string $exchange): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($exchange): void {
            $connection->delete(SecretSantaTables::QUESTION, ['exchange' => $exchange]);
            $connection->delete(SecretSantaTables::PARTICIPANT, ['exchange' => $exchange]);
            $connection->delete(SecretSantaTables::EXCHANGE, ['id' => $exchange]);
        });
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toQuestion(array $row): Question
    {
        $askedAt = $this->connection->convertToPHPValue($row['asked_at'], Types::DATETIME_UTC_IMMUTABLE);
        \assert($askedAt instanceof DateTimeImmutable);

        return new Question(
            $this->string($row['id']),
            $this->string($row['exchange']),
            $this->string($row['giver']),
            (int) $this->string($row['seq']),
            $this->string($row['question']),
            $askedAt,
            null === $row['answer'] ? null : $this->string($row['answer']),
        );
    }

    private function string(mixed $value): string
    {
        \assert(\is_scalar($value));

        return (string) $value;
    }
}
