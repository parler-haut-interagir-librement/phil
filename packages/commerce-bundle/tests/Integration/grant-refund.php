<?php

declare(strict_types=1);

/*
 * The second clerk of ServerRefundLockTestCase: opens a transaction, reads the payment — the snapshot of a repeatable
 * read starts there —, says "ready", grants a refund of the amount given, and prints "granted", "refused", or
 * "stale" when the payment changed since it was read. On MariaDB, the first attempt loses its lock, and the grant is run
 * again on the payment read anew.
 */

use Doctrine\ORM\OptimisticLockException;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Model\Refund;
use Phil\CommerceBundle\Infrastructure\Doctrine\RetriedTransaction;
use Phil\CommerceBundle\Tests\Integration\RefundLockStage;
use Phil\Money\Currency;
use Phil\Money\Money;

// The package installed on its own, or the monorepo.
require is_file(dirname(__DIR__, 2).'/vendor/autoload.php') ? dirname(__DIR__, 2).'/vendor/autoload.php' : dirname(__DIR__, 4).'/vendor/autoload.php';

[, $url, $paymentId, $minorUnits, $executed] = $argv;
$entityManager = RefundLockStage::entityManager($url);
$refunds = RefundLockStage::refunds($entityManager);
$attempts = 0;

try {
    new RetriedTransaction($entityManager)->run(static function () use ($entityManager, $refunds, $paymentId, $minorUnits, $executed, &$attempts): Refund {
        $payment = $entityManager->find(Payment::class, $paymentId) ?? throw new RuntimeException('No such payment.');

        if (1 === ++$attempts) {
            echo "ready\n";
        }

        $at = new DateTimeImmutable('2026-11-20 10:00:01');
        $refund = $refunds->grant($payment, Money::of((int) $minorUnits, Currency::of('CAD')), 'Second clerk', 'clerk-2', $at);

        if ('1' === $executed) {
            $refunds->execute($refund, 'clerk-2', $at);
        }

        return $refund;
    });
    echo "granted\n";
} catch (PaymentRefused) {
    echo "refused\n";
} catch (OptimisticLockException) {
    echo "stale\n";
}
