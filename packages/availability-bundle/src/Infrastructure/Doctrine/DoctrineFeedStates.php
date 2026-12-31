<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use JsonException;
use Override;
use Phil\Availability\Exception\InvalidFeed;
use Phil\Availability\Holidays\FeedState;
use Phil\AvailabilityBundle\Application\Contract\FeedStates;
use Phil\AvailabilityBundle\Domain\Model\StoredFeedState;
use Psr\Log\LoggerInterface;

/**
 * The states of the feeds, one row each, written outside any transaction: PostgreSQL gives one up after a duplicate key.
 */
final readonly class DoctrineFeedStates implements FeedStates
{
    private const array TYPES = ['checked_at' => Types::DATETIME_UTC_IMMUTABLE, 'failing' => Types::BOOLEAN];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ?LoggerInterface $logger = null,
    ) {
    }

    #[Override]
    public function load(string $feedId): ?FeedState
    {
        $json = $this->read($feedId);

        if (null === $json) {
            return null;
        }

        $state = $this->decode($feedId, $json);

        if (!$state instanceof FeedState) {
            $this->logger?->error('What was kept of the feed of holidays "{feed}" cannot be read: its holidays close nothing until it is read again.', ['feed' => $feedId]);
        }

        return $state;
    }

    #[Override]
    public function isDamaged(string $feedId): bool
    {
        $json = $this->read($feedId);

        return null !== $json && !$this->decode($feedId, $json) instanceof FeedState;
    }

    #[Override]
    public function save(FeedState $state): void
    {
        $connection = $this->entityManager->getConnection();
        $table = $this->table();
        $row = [
            'state' => json_encode($state->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            'checked_at' => $state->checkedAt,
            'failing' => $state->isFailing(),
        ];

        if ($connection->update($table, $row, ['feed' => $state->feedId], self::TYPES) > 0) {
            return;
        }

        try {
            $connection->insert($table, ['feed' => $state->feedId, ...$row], self::TYPES);
        } catch (UniqueConstraintViolationException) {
            // Another process wrote it first, or MySQL counted no row since nothing changed.
            $connection->update($table, $row, ['feed' => $state->feedId], self::TYPES);
        }
    }

    private function read(string $feedId): ?string
    {
        $json = $this->entityManager->getConnection()->fetchOne('SELECT state FROM '.$this->table().' WHERE feed = ?', [$feedId]);

        return \is_string($json) ? $json : null;
    }

    private function decode(string $feedId, string $json): ?FeedState
    {
        try {
            $data = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
            $state = \is_array($data) ? FeedState::fromArray($data) : null;
        } catch (JsonException|InvalidFeed) {
            return null;
        }

        return $feedId === $state?->feedId ? $state : null;
    }

    private function table(): string
    {
        return $this->entityManager->getClassMetadata(StoredFeedState::class)->getTableName();
    }
}
