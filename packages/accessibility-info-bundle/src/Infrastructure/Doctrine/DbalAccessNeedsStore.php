<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Override;
use Phil\AccessibilityInfoBundle\Domain\Contract\AccessNeedsStore;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;

/**
 * The sealed needs in the table `phil_accessibility_info_access_need`, one row by venue or event and participant.
 */
final readonly class DbalAccessNeedsStore implements AccessNeedsStore
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function put(InfoKey $key, string $participant, string $sealed): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($key, $participant, $sealed): void {
            $row = ['info_key' => $key->value, 'participant' => $participant];

            if (0 === $connection->update(AccessibilityInfoTables::ACCESS_NEEDS, ['sealed' => $sealed], $row)) {
                $connection->insert(AccessibilityInfoTables::ACCESS_NEEDS, [...$row, 'sealed' => $sealed]);
            }
        });
    }

    #[Override]
    public function get(InfoKey $key, string $participant): ?string
    {
        $sealed = $this->connection->fetchOne(
            'SELECT sealed FROM '.AccessibilityInfoTables::ACCESS_NEEDS.' WHERE info_key = ? AND participant = ?',
            [$key->value, $participant],
        );

        return \is_string($sealed) ? $sealed : null;
    }

    #[Override]
    public function remove(InfoKey $key, string $participant): void
    {
        $this->connection->delete(AccessibilityInfoTables::ACCESS_NEEDS, ['info_key' => $key->value, 'participant' => $participant]);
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
            // MySQL's default collations take "Ann" for "ann": two people, whose needs are never mixed.
            if ($participant === $row['participant']) {
                $sealed[$row['info_key']] = $row['sealed'];
            }
        }

        return $sealed;
    }
}
