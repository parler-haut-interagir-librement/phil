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

require dirname(__DIR__, 4).'/vendor/autoload.php';

[, $url, $paymentId, $minorUnits, $singleStep] = $argv;
$entityManager = RefundLockStage::entityManager($url);
$refunds = RefundLockStage::refunds($entityManager, '1' === $singleStep);
$attempts = 0;

try {
    new RetriedTransaction($entityManager)->run(static function () use ($entityManager, $refunds, $paymentId, $minorUnits, &$attempts): Refund {
        $payment = $entityManager->find(Payment::class, $paymentId) ?? throw new RuntimeException('No such payment.');

        if (1 === ++$attempts) {
            echo "ready\n";
        }

        return $refunds->grant($payment, Money::of((int) $minorUnits, Currency::of('CAD')), 'Second clerk', 'clerk-2', new DateTimeImmutable('2026-11-20 10:00:01'));
    });
    echo "granted\n";
} catch (PaymentRefused) {
    echo "refused\n";
} catch (OptimisticLockException) {
    echo "stale\n";
}
