<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure\Doctrine;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\SpeakersBundle\Infrastructure\Doctrine\InvitationSchemaListener;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(InvitationSchemaListener::class)]
final class SchemaTest extends TestCase
{
    public function testTheKeysOfMySqlCompareByteByByte(): void
    {
        $entityManager = World::entityManager(DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => '8.4.0']));
        $kept = [];

        foreach ($entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            $fields = [];

            foreach ($metadata->fieldMappings as $name => $mapping) {
                if (isset($mapping->options['collation'])) {
                    self::assertSame(['utf8mb4', 'utf8mb4_bin'], [$mapping->options['charset'] ?? null, $mapping->options['collation']]);
                    // The options the column has stay beside.
                    self::assertSame('id' === $name && SpeakerEvent::class !== $metadata->getName(), 'id' === $name && true === ($mapping->options['fixed'] ?? null));
                    $fields[] = $name;
                }
            }

            sort($fields);
            $kept[$metadata->getName()] = $fields;
        }

        $expected = array_map(static function (array $fields): array {
            sort($fields);

            return $fields;
        }, BinaryKeysListener::FIELDS);
        ksort($expected);
        ksort($kept);
        self::assertSame($expected, $kept);
        self::assertStringNotContainsString('COLLATE', implode(' ', $this->schema(World::inMemory()->entityManager)));
    }

    /**
     * Every text of a key or of an index compares so, but the name, which only sorts.
     */
    public function testNoKeyIsForgotten(): void
    {
        $entityManager = World::inMemory()->entityManager;

        foreach ($entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            $columns = $metadata->getIdentifierColumnNames();

            foreach ([...$metadata->table['indexes'] ?? [], ...$metadata->table['uniqueConstraints'] ?? []] as $index) {
                $columns = [...$columns, ...$index['columns'] ?? []];
            }

            $texts = array_filter(array_unique($columns), static fn (string $column): bool => 'string' === $metadata->getTypeOfField($metadata->getFieldForColumn($column)));
            $fields = array_map($metadata->getFieldForColumn(...), $texts);
            self::assertSame([], array_values(array_diff($fields, ['name'], BinaryKeysListener::FIELDS[$metadata->getName()] ?? [])), $metadata->getName());
        }
    }

    public function testTheTablesOfTheLinksComeWithTheSchema(): void
    {
        $entityManager = World::inMemory()->entityManager;
        $schema = implode("\n", $this->schema($entityManager));
        self::assertStringContainsString('CREATE TABLE '.DbalInvitationStore::INVITATION_TABLE, $schema);
        self::assertSame([], new SchemaTool($entityManager)->getUpdateSchemaSql($entityManager->getMetadataFactory()->getAllMetadata()));
    }

    /**
     * @return list<string>
     */
    private function schema(EntityManagerInterface $entityManager): array
    {
        /** @var list<ClassMetadata<object>> $all */
        $all = $entityManager->getMetadataFactory()->getAllMetadata();

        return new SchemaTool($entityManager)->getCreateSchemaSql($all);
    }
}
