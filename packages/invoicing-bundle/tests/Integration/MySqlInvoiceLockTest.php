<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Integration;

use Override;
use Phil\InvoicingBundle\Application\InvoiceDesk;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalTransactions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The lock of an invoice on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DbalInvoiceRepository::class)]
#[CoversClass(DbalTransactions::class)]
#[CoversClass(InvoiceDesk::class)]
final class MySqlInvoiceLockTest extends ServerInvoiceLockTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
