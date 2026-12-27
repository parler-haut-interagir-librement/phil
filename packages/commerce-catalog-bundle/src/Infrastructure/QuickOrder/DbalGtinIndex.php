<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Infrastructure\QuickOrder;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Gtin;
use Phil\Barcode\Isbn;
use Phil\CommerceQuickOrderBundle\Application\Port\GtinIndex;

/**
 * The `GtinIndex` of `phil/commerce-quick-order-bundle` on the catalogue's products: their EAN, UPC and ISBN, and the
 * GTINs their attributes hold — `gtin` by default —, kept in their own table by their fourteen digits, so that an EAN-13, its UPC-A and the ISBN
 * printed as it find the same products with one indexed read. A JSON attribute cannot be searched so on every
 * database, nor read as fourteen digits.
 *
 * `GtinIndexListener` keeps the table in step with the products the ORM writes; `rebuild()` fills it from the products
 * already stored. A value that is neither a GTIN nor an ISBN is left out.
 *
 * On MySQL and MariaDB the SKU is stored with the `utf8mb4_bin` collation, so that it compares byte by byte, as the
 * products' SKUs are told apart on PostgreSQL and SQLite.
 */
final readonly class DbalGtinIndex implements GtinIndex
{
    public const string TABLE = 'phil_commerce_catalog_gtin';

    /** The attribute of a product that holds its GTIN when the configuration names none. */
    public const string DEFAULT_ATTRIBUTE = 'gtin';

    /** The products read at once by `rebuild()`. */
    private const int BATCH = 500;

    private const string PRODUCTS = 'phil_commerce_catalog_product';

    /**
     * @param list<string> $attributes the attributes of a product that hold a GTIN or an ISBN, in order
     */
    public function __construct(
        private Connection $connection,
        private array $attributes = [self::DEFAULT_ATTRIBUTE],
    ) {
    }

    /**
     * Adds the table the schema lacks, for the application's migrations.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $sku = Column::editor()->setUnquotedName('sku')->setTypeName(Types::STRING)->setLength(64);

        if ($platform instanceof AbstractMySQLPlatform) {
            $sku->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $schema->edit()
            ->addTable(Table::editor()
                ->setUnquotedName(self::TABLE)
                ->setColumns(
                    Column::editor()->setUnquotedName('gtin')->setTypeName(Types::STRING)->setLength(14)->setFixed(true)->create(),
                    $sku->create(),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('gtin', 'sku')->create())
                ->setIndexes(Index::editor()->setUnquotedName('idx_phil_commerce_catalog_gtin_sku')->setUnquotedColumnNames('sku')->create())
                ->create())
            ->create();
    }

    #[Override]
    public function skusOf(Gtin $gtin): array
    {
        /** @var list<string> */
        return $this->connection->fetchFirstColumn('SELECT sku FROM '.self::TABLE.' WHERE gtin = ? ORDER BY sku', [$gtin->value]);
    }

    /**
     * Replaces what the index holds for a product with its codes and the GTINs of its attributes.
     *
     * @param array<string, string> $attributes the product's attributes, by name
     * @param list<string>          $codes      the product's EAN, UPC and ISBN
     */
    public function index(string $sku, array $attributes, array $codes = []): void
    {
        $this->connection->transactional(function () use ($sku, $attributes, $codes): void {
            $this->forget($sku);
            $this->insert($sku, $attributes, $codes);
        });
    }

    public function forget(string $sku): void
    {
        $this->connection->delete(self::TABLE, ['sku' => $sku]);
    }

    /**
     * Empties the index and fills it again from every product stored, a batch at a time.
     *
     * @return int the products indexed under one GTIN at least
     */
    public function rebuild(): int
    {
        return $this->connection->transactional(function (): int {
            $this->connection->executeStatement('DELETE FROM '.self::TABLE);
            $indexed = 0;
            $after = '';

            do {
                /** @var list<array{sku: string, attributes: string, codes: ?string}> $rows */
                $rows = $this->connection->fetchAllAssociative(
                    $this->connection->getDatabasePlatform()->modifyLimitQuery('SELECT sku, attributes, codes FROM '.self::PRODUCTS.' WHERE sku > ? ORDER BY sku', self::BATCH),
                    [$after],
                );

                foreach ($rows as $row) {
                    $after = $row['sku'];
                    $indexed += $this->insert($row['sku'], $this->decoded($row['attributes']), $this->decoded($row['codes'] ?? '{}')) > 0 ? 1 : 0;
                }
            } while (self::BATCH === \count($rows));

            return $indexed;
        });
    }

    /**
     * @param array<array-key, string> $attributes
     * @param array<array-key, string> $codes
     *
     * @return int the GTINs written
     */
    private function insert(string $sku, array $attributes, array $codes): int
    {
        $gtins = [];

        foreach ($codes as $code) {
            $gtin = $this->gtinOf($code);

            if ($gtin instanceof Gtin) {
                $gtins[] = $gtin->value;
            }
        }

        foreach ($this->attributes as $attribute) {
            $gtin = $this->gtinOf($attributes[$attribute] ?? '');

            if ($gtin instanceof Gtin) {
                $gtins[] = $gtin->value;
            }
        }

        $gtins = array_unique($gtins);

        foreach ($gtins as $gtin) {
            $this->connection->insert(self::TABLE, ['gtin' => $gtin, 'sku' => $sku]);
        }

        return \count($gtins);
    }

    /**
     * @return array<array-key, string>
     */
    private function decoded(string $json): array
    {
        $decoded = json_decode($json, true);

        return \is_array($decoded) ? array_filter($decoded, is_string(...)) : [];
    }

    private function gtinOf(string $value): ?Gtin
    {
        try {
            return Gtin::fromString(str_replace(['-', ' '], '', $value));
        } catch (InvalidBarcode) {
            // It may still be an ISBN-10, which is not a GTIN as written.
        }

        try {
            return Isbn::fromString($value)->toGtin();
        } catch (InvalidBarcode) {
            return null;
        }
    }
}
