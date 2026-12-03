<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use InvalidArgumentException;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantDataKeys;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantKeyScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\KeyManagement\Bridge\DoctrineDbal\DataKeyStore;
use Symfony\Component\KeyManagement\Exception\DataKeyNotFoundException;
use Symfony\Component\KeyManagement\StoredDataKey;
use Symfony\Component\KeyManagement\Test\InMemoryKms;

#[CoversClass(TenantDataKeys::class)]
final class TenantDataKeysTest extends TestCase
{
    private Connection $connection;

    private DataKeyStore $store;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $kms = new InMemoryKms();
        $this->store = new DataKeyStore($this->connection, new ServiceLocator(['local' => static fn (): InMemoryKms => $kms]), 'local', 'k1', 'secret');
        $this->store->createTable();
    }

    public function testTheKeysOfTheTenantAreDestroyedAndNoOthers(): void
    {
        $retail = TenantId::fromString('retail');
        $wholesale = TenantId::fromString('wholesale');
        $this->store->current(TenantKeyScope::of($retail, 'customer.note'));
        $this->store->current(TenantKeyScope::of($retail, 'customer.phone'));

        $kept = [
            $this->store->current(TenantKeyScope::of($wholesale, 'customer.note'))->reference,
            $this->store->current('customer.note')->reference,
            // A scope that starts like the tenant's without its separator.
            $this->store->current(rtrim(TenantKeyScope::prefix($retail), ':'))->reference,
        ];

        self::assertSame(2, $this->keys()->destroy($retail));
        self::assertEqualsCanonicalizing($kept, array_map(static fn (StoredDataKey $key): string => $key->reference, [...$this->store->all()]));
    }

    public function testTheStoreForgetsTheKeysItHeld(): void
    {
        $reference = $this->store->current(TenantKeyScope::of(TenantId::fromString('retail'), 'customer.note'))->reference;

        $this->keys()->destroy(TenantId::fromString('retail'));

        $this->expectException(DataKeyNotFoundException::class);
        $this->store->get($reference);
    }

    public function testATenantWithoutKeysDestroysNothing(): void
    {
        self::assertSame(0, $this->keys()->destroy(TenantId::fromString('retail')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function plainTables(): iterable
    {
        yield 'a name' => ['key_management_data_keys'];
        yield 'a qualified name' => ['keys.data_keys'];
        yield 'a name with digits' => ['_keys2'];
    }

    #[DataProvider('plainTables')]
    public function testAPlainTableIsAccepted(string $table): void
    {
        self::assertInstanceOf(TenantDataKeys::class, new TenantDataKeys($this->connection, $table, $this->store));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherTables(): iterable
    {
        yield 'empty' => [''];
        yield 'a statement' => ['keys; DROP TABLE customer'];
        yield 'a leading digit' => ['1keys'];
        yield 'two qualifiers' => ['a.b.c'];
        yield 'a trailing line' => ["keys\n"];
        yield 'quoted' => ['"keys"'];
    }

    #[DataProvider('otherTables')]
    public function testAnotherTableIsRefused(string $table): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('is not a plain name');

        new TenantDataKeys($this->connection, $table, $this->store);
    }

    private function keys(): TenantDataKeys
    {
        return new TenantDataKeys($this->connection, DataKeyStore::DEFAULT_TABLE, $this->store);
    }
}
