<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Schema\Schema;
use JsonException;
use Override;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface;
use Phil\SearchConsoleBundle\Infrastructure\Doctrine\DbalFigureStore;
use Phil\SearchConsoleBundle\Infrastructure\Doctrine\FigureTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use UnexpectedValueException;

#[CoversClass(DbalFigureStore::class)]
#[CoversClass(FigureTables::class)]
final class DbalFigureStoreTest extends FigureStoreContract
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (FigureTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    #[Override]
    protected function store(): FigureStoreInterface
    {
        return new DbalFigureStore($this->connection);
    }

    public function testAFailureLeavesTheDayAsItWas(): void
    {
        $store = $this->store();
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 1), [$this->row('2026-12-04', 'cats', 1)]);

        $this->connection->executeStatement('DROP TABLE '.FigureTables::ROWS);

        try {
            $store->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 9), []);
            self::fail('The failure went unnoticed.');
        } catch (TableNotFoundException) {
        }

        self::assertFalse($this->connection->isTransactionActive());
        self::assertEquals([$this->day('2026-12-04', 1)], $store->days('site', SearchType::Web, DateRange::day('2026-12-04')));
    }

    public function testForgettingIsOneTransaction(): void
    {
        $store = $this->store();
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 1), []);

        $this->connection->executeStatement('DROP TABLE '.FigureTables::ROWS);

        try {
            $store->forget('site');
            self::fail('The failure went unnoticed.');
        } catch (TableNotFoundException) {
        }

        self::assertSame('2026-12-04', $store->lastFinalDay('site', SearchType::Web));
    }

    public function testTheKeysAreKeptAsGoogleGaveThem(): void
    {
        $this->store()->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 1), [$this->row('2026-12-04', 'é/ü', 1)]);

        self::assertSame(
            ['{"date":"2026-12-04","query":"é/ü","page":"https://example.com/a?b=c"}', hash('sha256', '{"date":"2026-12-04","query":"é/ü","page":"https://example.com/a?b=c"}')],
            array_values((array) $this->connection->fetchAssociative('SELECT row_keys, key_hash FROM '.FigureTables::ROWS)),
        );
    }

    #[TestWith(['"text"', 'The keys of a stored row are a JSON object.'])]
    #[TestWith(['["a"]', 'The keys of a stored row are text by dimension.'])]
    #[TestWith(['{"date":1}', 'The keys of a stored row are text by dimension.'])]
    public function testStoredKeysAreRead(string $json, string $message): void
    {
        $this->store()->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 1), [$this->row('2026-12-04', 'cats', 1)]);
        $this->connection->executeStatement('UPDATE '.FigureTables::ROWS.' SET row_keys = ?', [$json]);

        $this->expectExceptionObject(new UnexpectedValueException($message));

        $this->store()->rows('site', SearchType::Web, '2026-12-04');
    }

    public function testDeepKeysAreRefused(): void
    {
        $this->store()->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 1), [$this->row('2026-12-04', 'cats', 1)]);
        $this->connection->executeStatement('UPDATE '.FigureTables::ROWS.' SET row_keys = ?', ['{"date":{"a":"b"}}']);

        $this->expectException(JsonException::class);

        $this->store()->rows('site', SearchType::Web, '2026-12-04');
    }

    #[TestWith(['clicks', "'many'", 'A stored count is not a number.'])]
    #[TestWith(['ctr', "'high'", 'A stored figure is not a number.'])]
    public function testStoredFiguresAreRead(string $column, string $value, string $message): void
    {
        $this->store()->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 1), [$this->row('2026-12-04', 'cats', 1)]);
        $this->connection->executeStatement('UPDATE '.FigureTables::ROWS.' SET '.$column.' = '.$value);

        $this->expectExceptionObject(new UnexpectedValueException($message));

        $this->store()->rows('site', SearchType::Web, '2026-12-04');
    }

    public function testStoredDaysAreRead(): void
    {
        $this->store()->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 1), []);
        $this->connection->executeStatement('UPDATE '.FigureTables::DAYS." SET impressions = 'x'");

        $this->expectExceptionObject(new UnexpectedValueException('A stored count is not a number.'));

        $this->store()->days('site', SearchType::Web, DateRange::day('2026-12-04'));
    }

    public function testFiguresReadAsTextAreTurnedIntoNumbers(): void
    {
        // As MySQL gives them to PDO without native types.
        $this->connection->executeStatement('DROP TABLE '.FigureTables::ROWS);
        $this->connection->executeStatement('CREATE TABLE '.FigureTables::ROWS.' (property TEXT, search_type TEXT, day TEXT, key_hash TEXT, row_keys TEXT, clicks TEXT, impressions TEXT, ctr TEXT, position TEXT, provisional TEXT)');
        $this->connection->executeStatement('INSERT INTO '.FigureTables::ROWS." VALUES ('site', 'web', '2026-12-04', 'x', '{\"query\":\"a\"}', '7', '70', '0.1', '2', '1')");

        $row = $this->store()->rows('site', SearchType::Web, '2026-12-04')[0];

        self::assertSame([7, 70, 0.1, 2.0, true], [$row->clicks, $row->impressions, $row->ctr, $row->position, $row->provisional]);
    }

    public function testAColumnLeftEmptyIsRefused(): void
    {
        $this->connection->executeStatement('DROP TABLE '.FigureTables::ROWS);
        $this->connection->executeStatement('CREATE TABLE '.FigureTables::ROWS.' (property TEXT, search_type TEXT, day TEXT, key_hash TEXT, row_keys TEXT NULL, clicks INTEGER, impressions INTEGER, ctr REAL, position REAL, provisional INTEGER)');
        $this->connection->executeStatement('INSERT INTO '.FigureTables::ROWS." VALUES ('site', 'web', '2026-12-04', 'x', NULL, 1, 1, 1.0, 1.0, 0)");

        $this->expectExceptionObject(new UnexpectedValueException('A stored column is not text.'));

        $this->store()->rows('site', SearchType::Web, '2026-12-04');
    }
}
