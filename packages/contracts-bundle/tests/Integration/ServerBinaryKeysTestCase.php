<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Model\Signer;
use Phil\ContractsBundle\Domain\Signing\SignerDetails;
use Phil\ContractsBundle\Domain\Template\ContractTemplate;
use Phil\ContractsBundle\Domain\Template\DocumentFormat;
use Phil\ContractsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ContractsBundle\Infrastructure\Doctrine\DoctrineContractRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the contracts and the signatures of `Ann`, `ann`, `ánn` and `Ann` followed by a space stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $before = $this->entityManager();
        $this->createTables($before);
        $this->populate($before);

        $connection = $before->getConnection();
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_contract', 'phil_contract_signer']);
        $rows = $read();
        self::assertNotContains([], $rows);

        $entityManager = $this->entityManager(new BinaryKeysListener());
        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $read());

        $contracts = new DoctrineContractRepository($entityManager);

        foreach (['ann', 'ánn', 'Ann '] as $party) {
            self::assertSame([[], []], [$contracts->ofParty($party), $contracts->signersWithReference($party)], $party);
        }

        $contracts->add($this->contract('018f0000-0000-7000-8000-00000000000b', 'ann'));
        $contracts->addSigner($this->signer('018f0000-0000-7000-8000-00000000000b', 'ann'));

        $entityManager->flush();
        $entityManager->clear();

        foreach (['Ann' => '018f0000-0000-7000-8000-00000000000a', 'ann' => '018f0000-0000-7000-8000-00000000000b'] as $party => $id) {
            self::assertSame([$id], array_map(static fn (Contract $contract): string => $contract->id, $contracts->ofParty($party)));
            self::assertSame([$id], array_map(static fn (Signer $signer): string => $signer->contractId, $contracts->signersWithReference($party)));
        }
    }

    private function contract(string $id, string $party): Contract
    {
        return Contract::draft($id, new ContractTemplate('lease', 1, 'Lease', DocumentFormat::Text, 'A lease.', ['tenant']), $party, 'A lease.', $this->at('2026-12-01'));
    }

    private function signer(string $id, string $reference): Signer
    {
        return Signer::of($id, 1, 'tenant', new SignerDetails('Ann', 'ann@example.org', $reference));
    }

    /**
     * The rows, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $entityManager->persist($this->contract('018f0000-0000-7000-8000-00000000000a', 'Ann'));
        $entityManager->persist($this->signer('018f0000-0000-7000-8000-00000000000a', 'Ann'));

        $entityManager->flush();
        $entityManager->clear();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * Without the listener, the mapping is that of the version before, whose keys kept the default collation.
     */
    protected function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager($this->connection, $config);

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
        }

        return $entityManager;
    }

    protected function createTables(EntityManager $entityManager): void
    {
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    protected function at(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day.' 10:00:00 UTC');
    }
}
