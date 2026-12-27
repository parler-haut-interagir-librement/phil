<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use InvalidArgumentException;
use JsonException;
use Phil\ActivitypubBundle\Domain\Exception\UnreadableKey;
use Phil\ActivitypubBundle\Domain\ValueObject\ActorKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Following;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalActorKeyStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalFollowerStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalFollowingStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalFollowRequestStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalObjectStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalSeenSignatureStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalServerFailureStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalSignatureVersionStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\FederationSchemaListener;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\FederationTables;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\KeySeal;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\Rows;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\RacingConnection;
use Phil\ActivitypubBundle\Tests\Fixtures\Stores;
use Phil\ActivitypubBundle\Tests\Fixtures\StoresTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

#[CoversClass(DbalActorKeyStore::class)]
#[CoversClass(DbalFollowRequestStore::class)]
#[CoversClass(DbalFollowerStore::class)]
#[CoversClass(DbalFollowingStore::class)]
#[CoversClass(DbalObjectStore::class)]
#[CoversClass(DbalSeenSignatureStore::class)]
#[CoversClass(DbalServerFailureStore::class)]
#[CoversClass(DbalSignatureVersionStore::class)]
#[CoversClass(FederationSchemaListener::class)]
#[CoversClass(FederationTables::class)]
#[CoversClass(KeySeal::class)]
#[CoversClass(Rows::class)]
#[CoversClass(UnreadableKey::class)]
final class SqliteStoresTest extends StoresTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    public function testThePrivateKeysAreSealedOnDisk(): void
    {
        $this->stores()->keys->add(new ActorKey(Address::of(Federation::LOCAL), 1, 'public', 'the private key'));
        $sealed = $this->connection->fetchOne('SELECT sealed_private_pem FROM '.FederationTables::KEYS);

        self::assertIsString($sealed);
        self::assertStringNotContainsString('the private key', (string) base64_decode($sealed, true));
        self::assertSame('the private key', new KeySeal(Stores::SECRET)->open(Federation::LOCAL.'#1', $sealed));
    }

    public function testAKeyCopiedToAnotherActorCannotBeOpened(): void
    {
        $keys = $this->stores()->keys;
        $keys->add(new ActorKey(Address::of(Federation::LOCAL), 1, 'public', 'private'));

        $this->connection->update(FederationTables::KEYS, ['actor_hash' => FederationTables::hashOf(self::CAROL)], ['key_number' => 1]);

        $this->expectExceptionObject(UnreadableKey::sealed(self::CAROL.'#1'));

        $keys->current(Address::of(self::CAROL));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function brokenSeals(): iterable
    {
        yield 'cut short' => [substr(new KeySeal(Stores::SECRET)->seal('k', 'private'), 0, 40)];
        yield 'shorter than its nonce' => ['YWJj'];
        yield 'not base64' => ['é'];
        yield 'made with another secret' => [new KeySeal(base64_encode(str_repeat('x', 32)))->seal('k', 'private')];
    }

    #[DataProvider('brokenSeals')]
    public function testABrokenSealIsNamed(string $sealed): void
    {
        $this->expectExceptionObject(UnreadableKey::sealed('k'));

        new KeySeal(Stores::SECRET)->open('k', $sealed);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badSecrets(): iterable
    {
        yield 'absent' => [''];
        yield 'too short' => [base64_encode(str_repeat('x', 31))];
        yield 'too long' => [base64_encode(str_repeat('x', 33))];
        yield 'not base64' => [str_repeat('é', 16)];
    }

    #[DataProvider('badSecrets')]
    public function testTheSecretMustBe32Bytes(string $secret): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('"phil_activitypub.key_secret" must be 32 bytes in base64: make them with "openssl rand -base64 32".'));

        new KeySeal($secret)->seal('k', 'private');
    }

    public function testARowInsertedMeanwhileIsUpdated(): void
    {
        $this->stores();
        $rows = new Rows($this->connection);
        $key = ['host_hash' => 'h'];
        self::assertTrue($rows->insert(FederationTables::SIGNATURE_VERSIONS, [...$key, 'host' => 'a', 'version' => '1']));

        $this->connection->transactional(static function () use ($rows, $key): void {
            self::assertFalse($rows->insert(FederationTables::SIGNATURE_VERSIONS, [...$key, 'host' => 'b', 'version' => '2']));
            $rows->save(FederationTables::SIGNATURE_VERSIONS, $key, ['host' => 'c', 'version' => '3']);
        });

        self::assertSame(['host_hash' => 'h', 'host' => 'c', 'version' => '3'], $this->connection->fetchAssociative('SELECT * FROM '.FederationTables::SIGNATURE_VERSIONS));
    }

    /**
     * @return iterable<string, array{Closure(): mixed, string}>
     */
    public static function badColumns(): iterable
    {
        yield 'a text' => [static fn (): string => Rows::text(['x' => null], 'x'), 'text'];
        yield 'a text that is a number' => [static fn (): string => Rows::text(['x' => 1], 'x'), 'text'];
        yield 'a number' => [static fn (): int => Rows::number(['x' => 'a'], 'x'), 'number'];
        yield 'a column left out' => [static fn (): int => Rows::number([], 'x'), 'number'];
        yield 'a date' => [static fn (): DateTimeImmutable => Rows::moment(['x' => 'yesterday'], 'x'), 'date'];
    }

    /**
     * @param Closure(): mixed $read
     */
    #[DataProvider('badColumns')]
    public function testAColumnOfAnotherTypeIsNamed(Closure $read, string $kind): void
    {
        $this->expectExceptionObject(new UnexpectedValueException('The column "x" holds no '.$kind.'.'));

        $read();
    }

    public function testWhatTheRowsHold(): void
    {
        $stores = $this->stores();
        $alice = Address::of(Federation::LOCAL);
        $follower = self::follower('bob');
        $stores->following->save(new Following($alice, $alice, $follower->actor, $follower->inbox));
        $stores->objects->save(new PublishedObject($alice, $alice, ['a' => 'é/'], false, Federation::at()));

        self::assertSame(0, $this->connection->fetchOne('SELECT accepted FROM '.FederationTables::FOLLOWING));
        self::assertSame(['document' => '{"a":"é/"}', 'listed' => 0, 'is_public' => 0], $this->connection->fetchAssociative('SELECT document, listed, is_public FROM '.FederationTables::OBJECTS));
    }

    public function testATextThatCannotBeWrittenIsNotKeptEmpty(): void
    {
        $alice = Address::of(Federation::LOCAL);

        $this->expectException(JsonException::class);

        $this->stores()->objects->save(new PublishedObject($alice, $alice, ['a' => "\xff"], true, Federation::at()));
    }

    public function testARowInsertedBetweenTheLookAndTheInsertionIsUpdated(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => RacingConnection::class]);
        self::assertInstanceOf(RacingConnection::class, $connection);
        Stores::in($connection);
        $connection->rival = static function () use ($connection): void {
            $connection->insert(FederationTables::SIGNATURE_VERSIONS, ['host_hash' => 'h', 'host' => 'theirs', 'version' => '1']);
        };
        new Rows($connection)->save(FederationTables::SIGNATURE_VERSIONS, ['host_hash' => 'h'], ['host' => 'ours', 'version' => '2']);

        self::assertSame(['host_hash' => 'h', 'host' => 'ours', 'version' => '2'], $connection->fetchAssociative('SELECT * FROM '.FederationTables::SIGNATURE_VERSIONS));
    }

    public function testTheColumnsAndTheIndexes(): void
    {
        $optional = [];
        $lengths = [];
        $indexes = [];

        foreach (FederationTables::configure(Schema::editor()->create())->getTables() as $table) {
            foreach ($table->getColumns() as $column) {
                $name = $column->getObjectName()->toString();

                if (!$column->getNotnull()) {
                    $optional[] = $name;
                }

                if (str_ends_with($name, '_hash')) {
                    $lengths[] = $column->getLength();
                }
            }

            foreach ($table->getIndexes() as $index) {
                $indexes[$index->getObjectName()->toString()] = array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns());
            }
        }

        self::assertSame(['shared_inbox', 'shared_inbox', 'deleted_at'], $optional);
        self::assertSame([64], array_values(array_unique($lengths)));
        self::assertSame(['actor_hash', 'asked_at'], $indexes['idx_phil_activitypub_asked'] ?? null);
        self::assertSame(['actor_hash', 'listed', 'published_at'], $indexes['idx_phil_activitypub_listed'] ?? null);
    }

    public function testAColumnMayComeWithFractionsOfASecond(): void
    {
        self::assertSame('2026-12-07 12:00:00.000000 UTC', Rows::moment(['x' => '2026-12-07 12:00:00.123456'], 'x')->format('Y-m-d H:i:s.u T'));
        self::assertSame(7, Rows::number(['x' => '7'], 'x'));
    }

    public function testTheTablesOfTheSchema(): void
    {
        $schema = FederationTables::configure(Schema::editor()->create());
        $names = [
            'phil_activitypub_followers', 'phil_activitypub_follow_requests', 'phil_activitypub_following', 'phil_activitypub_objects',
            'phil_activitypub_server_failures', 'phil_activitypub_signature_versions', 'phil_activitypub_seen_signatures', 'phil_activitypub_keys',
        ];

        self::assertSame($names, array_map(static fn (Table $table): string => $table->getObjectName()->toString(), $schema->getTables()));
        self::assertCount(8, FederationTables::configure($schema)->getTables());

        $indexes = [];

        foreach ($schema->getTables() as $table) {
            foreach ($table->getIndexes() as $index) {
                $indexes[] = $index->getObjectName()->toString();
            }
        }

        self::assertEqualsCanonicalizing([
            'idx_phil_activitypub_follower', 'idx_phil_activitypub_requester', 'idx_phil_activitypub_asked', 'idx_phil_activitypub_remote',
            'idx_phil_activitypub_follow', 'idx_phil_activitypub_listed', 'idx_phil_activitypub_valid',
        ], array_values(array_filter($indexes, static fn (string $name): bool => str_starts_with($name, 'idx_'))));
    }

    public function testTheHashesAreBinaryOnMySqlOnly(): void
    {
        $collations = static fn (Schema $schema): array => array_values(array_unique(array_merge(...array_map(
            static fn (Table $table): array => array_map(static fn (Column $column): ?string => $column->getCollation(), array_filter($table->getColumns(), static fn (Column $column): bool => str_ends_with($column->getObjectName()->toString(), '_hash'))),
            $schema->getTables(),
        ))));

        self::assertSame(['utf8mb4_bin'], $collations(FederationTables::configure(Schema::editor()->create(), new MySQLPlatform())));
        self::assertSame([null], $collations(FederationTables::configure(Schema::editor()->create(), new PostgreSQLPlatform())));
    }

    public function testTheSchemaOfItsOwnConnectionGainsTheTables(): void
    {
        $listener = new FederationSchemaListener($this->connection);

        self::assertCount(8, $this->generated($listener, $this->connection)->getTables());
        self::assertSame([], $this->generated($listener, DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]))->getTables());
    }

    protected function stores(): Stores
    {
        return Stores::in($this->connection);
    }

    private function generated(FederationSchemaListener $listener, Connection $connection): Schema
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());
        $listener->postGenerateSchema($event);

        return $event->getSchema();
    }
}
