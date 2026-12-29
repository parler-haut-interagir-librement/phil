<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Integration;

use Override;
use Phil\InvoicingBundle\Application\InvoiceDesk;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalTransactions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The lock of an invoice on MariaDB 11.8, read from `PHIL_TEST_MARIADB_URL`.
 */
#[CoversClass(DbalInvoiceRepository::class)]
#[CoversClass(DbalTransactions::class)]
#[CoversClass(InvoiceDesk::class)]
#[Group('mariadb')]
final class MariaDbInvoiceLockTest extends ServerInvoiceLockTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MARIADB_URL';
    }
}
