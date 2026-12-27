<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\AccessibilityInfoBundle\Domain\Contract\AccessNeedsStore;
use Phil\AccessibilityInfoBundle\Domain\Exception\InvalidAccessNeeds;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;

/**
 * The sealed needs in the table `phil_accessibility_info_access_need`, one row by venue or event and participant.
 */
final readonly class DbalAccessNeedsStore implements AccessNeedsStore
{
    /** MySQL's `utf8mb4_bin` ignores the spaces that end a text: without the lengths, `ann ` would equal `ann`. */
    private const string OF_PARTICIPANT = 'participant = ? AND LENGTH(participant) = LENGTH(?)';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function put(InfoKey $key, string $participant, string $sealed): void
    {
        try {
            $this->connection->transactional(static function (Connection $connection) use ($key, $participant, $sealed): void {
                $updated = $connection->executeStatement(
                    'UPDATE '.AccessibilityInfoTables::ACCESS_NEEDS.' SET sealed = ? WHERE info_key = ? AND '.self::OF_PARTICIPANT,
                    [$sealed, $key->value, $participant, $participant],
                );

                if (0 === $updated) {
                    $connection->insert(AccessibilityInfoTables::ACCESS_NEEDS, ['info_key' => $key->value, 'participant' => $participant, 'sealed' => $sealed]);
                }
            });
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            throw InvalidAccessNeeds::alreadyHeld($uniqueConstraintViolationException);
        }
    }

    #[Override]
    public function get(InfoKey $key, string $participant): ?string
    {
        $sealed = $this->connection->fetchOne(
            'SELECT sealed FROM '.AccessibilityInfoTables::ACCESS_NEEDS.' WHERE info_key = ? AND '.self::OF_PARTICIPANT,
            [$key->value, $participant, $participant],
        );

        return \is_string($sealed) ? $sealed : null;
    }

    #[Override]
    public function remove(InfoKey $key, string $participant): void
    {
        $this->connection->executeStatement(
            'DELETE FROM '.AccessibilityInfoTables::ACCESS_NEEDS.' WHERE info_key = ? AND '.self::OF_PARTICIPANT,
            [$key->value, $participant, $participant],
        );
    }

    #[Override]
    public function all(InfoKey $key): array
    {
        $sealed = [];

        foreach ($this->connection->iterateAssociative(
            'SELECT participant, sealed FROM '.AccessibilityInfoTables::ACCESS_NEEDS.' WHERE info_key = ? ORDER BY participant',
            [$key->value],
        ) as $row) {
            /** @var array{participant: string, sealed: string} $row */
            $sealed[$row['participant']] = $row['sealed'];
        }

        return $sealed;
    }

    #[Override]
    public function ofParticipant(string $participant): array
    {
        $sealed = [];

        foreach ($this->connection->iterateAssociative(
            'SELECT info_key, participant, sealed FROM '.AccessibilityInfoTables::ACCESS_NEEDS.' WHERE participant = ? ORDER BY info_key',
            [$participant],
        ) as $row) {
            /** @var array{info_key: string, participant: string, sealed: string} $row */
            // Compared here too: a table not migrated to `utf8mb4_bin` takes "Ann" for "ann", two people.
            if ($participant === $row['participant']) {
                $sealed[$row['info_key']] = $row['sealed'];
            }
        }

        return $sealed;
    }
}
