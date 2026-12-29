<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Integration;

use Override;
use Phil\CommerceBundle\Infrastructure\Doctrine\BinaryKeysListener;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The tables on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`, whose default collation folds case and accents: the
 * identifiers take `utf8mb4_bin`. MariaDB keeps a JSON column as a `longtext` of that very collation: those are left out.
 */
#[CoversClass(BinaryKeysListener::class)]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $connection = $this->connection();

        foreach ([
            'phil_commerce_deferred_sale' => ['order_number'],
            'phil_commerce_order' => ['customer', 'number'],
            'phil_commerce_order_change' => ['confirmed_by', 'order_number', 'prepared_by'],
            'phil_commerce_order_state_change' => ['actor', 'order_number'],
            'phil_commerce_payment' => ['charge_key', 'external_reference', 'method', 'order_number'],
            'phil_commerce_payment_link' => ['order_number'],
            'phil_commerce_quote' => ['customer', 'order_number'],
            'phil_commerce_receipt' => ['order_number'],
            'phil_commerce_refund' => ['executed_by', 'granted_by', 'order_number'],
            'phil_commerce_wish_list' => ['id', 'owner'],
        ] as $table => $columns) {
            self::assertSame($columns, $connection->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE <> 'longtext' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
