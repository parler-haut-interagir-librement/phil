<?php

declare(strict_types=1);

/*
 * The second change of ServerInvoiceLockTestCase, in a process of its own: says "ready", then pays the invoice the
 * amount given, voids it when the amount is "void", or, given the identifier of another invoice, locks the first one and
 * then the other, against the order of the test. It prints "done" with the number of attempts, or "refused".
 */

use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalTransactions;
use Phil\InvoicingBundle\Tests\Integration\InvoiceLockStage;
use Phil\Money\Currency;
use Phil\Money\Money;

// The package installed on its own, or the monorepo.
require is_file(dirname(__DIR__, 2).'/vendor/autoload.php') ? dirname(__DIR__, 2).'/vendor/autoload.php' : dirname(__DIR__, 4).'/vendor/autoload.php';

[, $url, $id, $change] = $argv;
$connection = InvoiceLockStage::connection($url);
$connection->fetchOne('SELECT 1');
$attempts = 1;

try {
    if (is_numeric($change)) {
        echo "ready\n";
        InvoiceLockStage::desk($connection)->recordPayment($id, 'second', Money::of((int) $change, Currency::of('CAD')), 'card');
    } elseif ('void' === $change) {
        echo "ready\n";
        InvoiceLockStage::desk($connection)->void($id, 'Billed twice');
    } else {
        $attempts = 0;
        $invoices = new DbalInvoiceRepository($connection);
        new DbalTransactions($connection)->run(static function () use ($invoices, $id, $change, &$attempts): void {
            $invoices->findForChange($id);

            if (1 === ++$attempts) {
                echo "ready\n";
                usleep(400_000);
            }

            $invoices->findForChange($change);
        });
    }

    echo "done {$attempts}\n";
} catch (InvalidInvoice) {
    echo "refused\n";
}
