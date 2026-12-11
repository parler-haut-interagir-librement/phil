<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Infrastructure\Commerce;

use Phil\AccountingExportBundle\Domain\ValueObject\Activity;
use Phil\CommerceBundle\Domain\Model\Receipt;
use Phil\CommerceBundle\Domain\Receipt\DocumentKind;
use Phil\Money\Money;

/**
 * A receipt or a credit note of phil/commerce-bundle as the activity of a payout: a receipt is a sale, a credit note a
 * refund, each with its taxes by rate code and, before them, what is left of its total — lines, delivery, discounts.
 * A tax the prices included is taken out of the total as well, so that the sales are posted before every tax.
 */
final class ReceiptActivity
{
    private function __construct()
    {
    }

    public static function of(Receipt $receipt): Activity
    {
        $refund = DocumentKind::CreditNote === $receipt->kind;
        $positive = static fn (Money $amount): Money => $refund ? $amount->negate() : $amount;
        $taxes = array_map($positive, $receipt->taxes());
        $net = $positive($receipt->total());

        foreach ($taxes as $amount) {
            $net = $net->subtract($amount);
        }

        return $refund ? Activity::refund($receipt->number, $net, $taxes) : Activity::sale($receipt->number, $net, $taxes);
    }
}
