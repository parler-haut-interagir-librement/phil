<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCartRepository;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCheckoutRepository;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCustomerOrders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineCartRepository::class)]
#[CoversClass(DoctrineCheckoutRepository::class)]
#[CoversClass(DoctrineCustomerOrders::class)]
#[Group('mysql')]
final class MySqlRepositoryTest extends RepositoryTestCase
{
    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $connection = $this->entityManager->getConnection();
        $tables = ['phil_storefront_cart', 'phil_storefront_checkout'];

        foreach ($tables as $table) {
            $connection->executeStatement('ALTER TABLE '.$table.' MODIFY order_number VARCHAR(64) COLLATE utf8mb4_0900_ai_ci NOT NULL');
        }

        $connection->executeStatement('ALTER TABLE phil_storefront_checkout MODIFY claimed_by VARCHAR(255) COLLATE utf8mb4_0900_ai_ci DEFAULT NULL');

        $at = new DateTimeImmutable('2026-12-01 10:00');

        foreach (['A-1' => 'Ann', 'B-1' => 'ann'] as $number => $customer) {
            $checkout = $this->placed($number, '2026-12-01 10:00');
            $checkout->claim($customer, $at);
            $this->entityManager->persist(Cart::open(hash('sha256', $number), $number, 'web', $at));
            $this->entityManager->persist($checkout);
        }

        $this->entityManager->flush();
        $this->entityManager->clear();

        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table.' ORDER BY 1'), $tables);
        $rows = $read();
        self::assertSame([2, 2], array_map(count(...), $rows));

        $diff = fn (): array => array_values(array_filter(
            new SchemaTool($this->entityManager)->getUpdateSchemaSql($this->entityManager->getMetadataFactory()->getAllMetadata()),
            static fn (string $sql): bool => str_contains($sql, 'phil_storefront_'),
        ));
        $migration = $diff();
        self::assertCount(2, $migration);

        foreach ($migration as $sql) {
            $connection->executeStatement($sql);
        }

        self::assertSame([], $diff());
        self::assertSame($rows, $read());

        $checkouts = new DoctrineCheckoutRepository($this->entityManager);
        self::assertNull($checkouts->find('a-1'));
        self::assertSame('A-1', $checkouts->find('A-1')?->orderNumber);
        self::assertSame(['B-1'], $connection->fetchFirstColumn("SELECT order_number FROM phil_storefront_checkout WHERE claimed_by = 'ann'"));
    }

    public function testTheOrdersOfACustomerAreFoundByTheirIndexes(): void
    {
        $this->assertCustomerOrdersUseIndexes('"type":"ALL"');
    }

    #[Override]
    protected function url(): ?string
    {
        $url = getenv('PHIL_TEST_MYSQL_URL');

        return \is_string($url) && '' !== $url ? $url : null;
    }
}
