<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\InvoicingBundle\Application\InvoiceDesk;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Domain\ValueObject\ReminderPolicy;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalTransactions;
use Phil\InvoicingBundle\Infrastructure\Memory\SequentialInvoiceNumbers;
use Symfony\Component\Clock\MockClock;

/**
 * The desk on a server, as the bundle wires it: shared by `ServerInvoiceLockTestCase` and the second change it starts in
 * a process of its own, `change-invoice.php`.
 */
final class InvoiceLockStage
{
    private function __construct()
    {
    }

    public static function connection(string $url): Connection
    {
        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'mariadb' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    public static function desk(Connection $connection): InvoiceDesk
    {
        return new InvoiceDesk(new DbalInvoiceRepository($connection), new SequentialInvoiceNumbers(), new DbalTransactions($connection), new MockClock('2026-12-01'), PaymentTerms::net(30), ReminderPolicy::of());
    }
}
