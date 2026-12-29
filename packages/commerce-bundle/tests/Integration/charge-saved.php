<?php

declare(strict_types=1);

/*
 * One worker of ServerOffSessionChargesTestCase, in a process of its own: charges the order under the key "balance",
 * and prints the payment and its state. The processor takes 0.6 s to answer, or kills the worker once the money is taken.
 */

use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\CommerceBundle\Infrastructure\Doctrine\OffSessionCharges;
use Phil\CommerceBundle\Tests\Functional\App\TestKernel;
use Phil\CommerceBundle\Tests\Unit\Support\LedgerGateway;

// The package installed on its own, or the monorepo.
require is_file(dirname(__DIR__, 2).'/vendor/autoload.php') ? dirname(__DIR__, 2).'/vendor/autoload.php' : dirname(__DIR__, 4).'/vendor/autoload.php';

[, $ledger, $outcome] = $_SERVER['argv'];
$kernel = new TestKernel('test', true);
$kernel->boot();
$container = $kernel->getContainer();

$processor = $container->get(LedgerGateway::class);
$charges = $container->get(OffSessionCharges::class);
assert($processor instanceof LedgerGateway && $charges instanceof OffSessionCharges);
$processor->ledger = $ledger;
$processor->next = $outcome;
$processor->delay = 600_000;
$processor->forgetsKeys = true;

$payment = $charges->charge('2026-0001', SavedPaymentMethod::of('sepa_debit', 'cus_1', 'pm_1'), 'balance', new DateTimeImmutable('2026-12-29T10:00:00Z'));
echo $payment->id, ' ', $payment->state()->value;
