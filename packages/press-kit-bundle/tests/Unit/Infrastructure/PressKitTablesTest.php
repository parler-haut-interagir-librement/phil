<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use Phil\PressKitBundle\Infrastructure\Doctrine\PressKitTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PressKitTables::class)]
final class PressKitTablesTest extends TestCase
{
    public function testTheTableHoldsTheKeyWhetherPublishedAndTheDocument(): void
    {
        $table = PressKitTables::configure(Schema::editor()->create())->getTable('phil_press_kit_kit');

        self::assertSame(['kit_key', 'published', 'document'], array_map(static fn (Column $column): string => $column->getObjectName()->toString(), $table->getColumns()));
        self::assertSame(64, $table->getColumn('kit_key')->getLength());
        self::assertSame(Types::BOOLEAN, $table->getColumn('published')->getTypeName());
        self::assertSame(Types::TEXT, $table->getColumn('document')->getTypeName());
        self::assertSame(Types::STRING, $table->getColumn('kit_key')->getTypeName());
        self::assertSame(['kit_key'], array_map(static fn (UnqualifiedName $name): string => $name->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertNull($table->getColumn('kit_key')->getCollation());
    }

    public function testOnMySqlTheKeyComparesByteByByte(): void
    {
        $table = PressKitTables::configure(Schema::editor()->create(), 'app_', new MySQLPlatform())->getTable('app_kit');

        self::assertSame('utf8mb4_bin', $table->getColumn('kit_key')->getCollation());
        self::assertSame('utf8mb4', $table->getColumn('kit_key')->getCharset());
        self::assertNull(PressKitTables::configure(Schema::editor()->create(), 'app_', new PostgreSQLPlatform())->getTable('app_kit')->getColumn('kit_key')->getCollation());
    }

    public function testATableAlreadyThereIsKept(): void
    {
        $schema = PressKitTables::configure(Schema::editor()->create());

        self::assertSame($schema, PressKitTables::configure($schema));
    }

    public function testThePrefixNamesTheTable(): void
    {
        self::assertSame('phil_press_kit_kit', PressKitTables::kits());
        self::assertSame('a_kit', PressKitTables::kits('a_'));
        self::assertSame(str_repeat('a', 40).'kit', PressKitTables::kits(str_repeat('a', 40)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badPrefixes(): iterable
    {
        yield 'empty' => [''];
        yield 'digit first' => ['1a'];
        yield 'capital' => ['App_'];
        yield 'too long' => [str_repeat('a', 41)];
        yield 'new line' => ["a\n"];
        yield 'quote' => ["a'"];
    }

    #[DataProvider('badPrefixes')]
    public function testABadPrefixIsRefused(string $prefix): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(\sprintf('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; "%s" is not.', $prefix)));

        PressKitTables::kits($prefix);
    }
}
