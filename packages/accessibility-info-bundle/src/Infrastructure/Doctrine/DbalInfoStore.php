<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Override;
use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfo\Format\AccessibilityInfoJson;
use Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;

/**
 * The information in the table `phil_accessibility_info`, in the stored form of phil/accessibility-info, read back
 * through its strict reader.
 */
final readonly class DbalInfoStore implements InfoStore
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function find(InfoKey $key): ?AccessibilityInfo
    {
        $document = $this->connection->fetchOne(
            'SELECT document FROM '.AccessibilityInfoTables::INFOS.' WHERE info_key = ?',
            [$key->value],
        );

        return \is_string($document) ? AccessibilityInfoJson::decode($document) : null;
    }

    #[Override]
    public function save(InfoKey $key, AccessibilityInfo $info): void
    {
        $document = AccessibilityInfoJson::encode($info);

        $this->connection->transactional(static function (Connection $connection) use ($key, $document): void {
            if (0 === $connection->update(AccessibilityInfoTables::INFOS, ['document' => $document], ['info_key' => $key->value])) {
                $connection->insert(AccessibilityInfoTables::INFOS, ['info_key' => $key->value, 'document' => $document]);
            }
        });
    }

    #[Override]
    public function remove(InfoKey $key): void
    {
        $this->connection->delete(AccessibilityInfoTables::INFOS, ['info_key' => $key->value]);
    }
}
