<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\LocaleBundle\Domain\Model\AccountLocale;
use Phil\LocaleBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\LocaleBundle\Infrastructure\Doctrine\DoctrineAccountLocaleRepository;
use Phil\LocaleBundle\Tests\Unit\Fixture\Accounts;
use Phil\LocaleDimensions\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccountLocale::class)]
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineAccountLocaleRepository::class)]
final class DoctrineAccountLocaleRepositoryTest extends TestCase
{
    public function testTheLanguageOfEachAccount(): void
    {
        $accounts = $this->onSqlite();
        self::assertNull($accounts->localeOf('ada'));

        $accounts->save('ada', Locale::fromString('fr'));
        $accounts->save('Ada', Locale::fromString('en'));
        $accounts->save('ada', Locale::fromString('fr_CA'));
        self::assertSame(['fr_CA', 'en', null], [$accounts->localeOf('ada'), $accounts->localeOf('Ada'), $accounts->localeOf('ada ')]);

        $accounts->forget('ada');
        $accounts->forget('ada');
        self::assertSame([null, 'en'], [$accounts->localeOf('ada'), $accounts->localeOf('Ada')]);
    }

    #[DataProvider('identifiers')]
    public function testAnIdentifierNoRowCanHoldNeverReachesTheDatabase(string $account): void
    {
        $connection = $this->createMock(Connection::class);

        foreach (['fetchAssociative', 'transactional', 'update', 'delete'] as $method) {
            $connection->expects($this->never())->method($method);
        }

        $accounts = $this->on($connection);
        $accounts->save($account, Locale::fromString('fr'));
        $accounts->forget($account);
        self::assertNull($accounts->localeOf($account));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function identifiers(): iterable
    {
        yield 'a null character' => ["ada\0"];
        yield 'too long' => [str_repeat('a', AccountLocale::MAX_ACCOUNT_LENGTH + 1)];
    }

    /**
     * MySQL and MariaDB give the row of `ada` for `ada `.
     */
    public function testTheRowOfAnotherAccountIsLeftAlone(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAssociative')->willReturn(['account' => 'ada', 'locale' => 'fr']);
        $connection->expects($this->once())->method('transactional')->willThrowException(self::createStub(UniqueConstraintViolationException::class));
        $connection->expects($this->never())->method('update');
        $connection->expects($this->never())->method('delete');

        $accounts = $this->on($connection);
        self::assertNull($accounts->localeOf('ada '));
        $accounts->save('ada ', Locale::fromString('en'));
        $accounts->forget('ada ');
    }

    public function testTheInsertRunsInATransactionOfItsOwn(): void
    {
        $entityManager = Accounts::entityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        Accounts::createTable($entityManager);
        $accounts = new DoctrineAccountLocaleRepository($entityManager);
        $connection = $entityManager->getConnection();
        $accounts->save('ada', Locale::fromString('fr'));

        $connection->beginTransaction();
        $accounts->save('ada', Locale::fromString('en'));
        self::assertTrue($entityManager->isOpen());
        self::assertFalse($connection->isRollbackOnly());
        $connection->commit();
        self::assertSame('en', $accounts->localeOf('ada'));
    }

    public function testTheIdentifierIsBinaryOnMySqlAndMariaDbAlone(): void
    {
        foreach ([
            ['driver' => 'pdo_mysql', 'serverVersion' => '8.4.0'],
            ['driver' => 'pdo_mysql', 'serverVersion' => '11.8.0-MariaDB'],
            ['driver' => 'pdo_sqlite', 'memory' => true],
        ] as $parameters) {
            $entityManager = Accounts::entityManager(DriverManager::getConnection($parameters));
            $table = new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata())->getTable('phil_locale_account');
            $isMySql = 'pdo_mysql' === $parameters['driver'];

            self::assertSame($isMySql ? ['utf8mb4', 'utf8mb4_bin'] : [null, null], [$table->getColumn('account')->getCharset(), $table->getColumn('account')->getCollation()]);
            self::assertNull($table->getColumn('locale')->getCollation());
        }
    }

    /**
     * MySQL refuses a longer text, or cuts it, according to its mode.
     */
    public function testTheColumnsHoldTheLongestValues(): void
    {
        $row = new AccountLocale(str_repeat('é', AccountLocale::MAX_ACCOUNT_LENGTH), 'zh_Hant_TW');
        $metadata = Accounts::entityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]))->getClassMetadata($row::class);

        self::assertTrue(AccountLocale::canName($row->account));
        self::assertSame([191, 16], [$metadata->getFieldMapping('account')->length, $metadata->getFieldMapping('locale')->length]);
    }

    private function onSqlite(): DoctrineAccountLocaleRepository
    {
        $entityManager = Accounts::entityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        Accounts::createTable($entityManager);

        return new DoctrineAccountLocaleRepository($entityManager);
    }

    private function on(Connection $connection): DoctrineAccountLocaleRepository
    {
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        return new DoctrineAccountLocaleRepository($entityManager);
    }
}
