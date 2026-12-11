<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Domain\Service;

use Phil\AccountingExportBundle\Domain\ActivityKind;
use Phil\AccountingExportBundle\Domain\ValueObject\Account;
use Phil\AccountingExportBundle\Domain\ValueObject\ChartOfAccounts;
use Phil\AccountingExportBundle\Domain\ValueObject\JournalEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Payout;
use Phil\AccountingExportBundle\Domain\ValueObject\Posting;
use Phil\Money\Money;

/**
 * Writes a payout as one balanced entry, the way A2X summarises a processor's deposit: the deposit debited to the bank,
 * the sales credited and the refunds debited, each tax credited net of its refunds, the fees debited, the gift cards
 * sold credited to their liability. Whatever the deposit and the activity disagree on goes to the difference account,
 * so that the entry balances and the gap stays in sight.
 *
 * One posting per account, in the order of first use, none at zero.
 */
final readonly class PayoutJournal
{
    public function entryFor(Payout $payout, ChartOfAccounts $chart): JournalEntry
    {
        $zero = Money::zero($payout->deposited->currency);
        $sales = $zero;
        $refunds = $zero;
        $fees = $zero;
        $giftCards = $zero;
        /** @var array<string, Money> $taxes */
        $taxes = [];

        foreach ($payout->activities as $activity) {
            match ($activity->kind) {
                ActivityKind::Sale => $sales = $sales->add($activity->net),
                ActivityKind::Refund => $refunds = $refunds->add($activity->net),
                ActivityKind::Fee => $fees = $fees->add($activity->net),
                ActivityKind::GiftCardSold => $giftCards = $giftCards->add($activity->net),
            };

            foreach ($activity->taxes as $code => $amount) {
                $taxes[$code] = ($taxes[$code] ?? $zero)->add(ActivityKind::Refund === $activity->kind ? $amount->negate() : $amount);
            }
        }

        /** @var array<string, Posting> $postings */
        $postings = [];
        // Two parts the chart sends to one account, the refunds to the sales by default, make one posting of it.
        $add = static function (Account $account, Money $amount) use (&$postings): void {
            $sum = isset($postings[$account->name]) ? $postings[$account->name]->amount->add($amount) : $amount;
            $postings[$account->name] = new Posting($account, $sum);
        };

        $add($chart->bank, $payout->deposited);
        $add($chart->sales, $sales->negate());
        $add($chart->refunds, $refunds);

        foreach ($taxes as $code => $amount) {
            $add($chart->tax($code), $amount->negate());
        }

        $add($chart->fees, $fees);
        $add($chart->giftCards, $giftCards->negate());
        $add($chart->difference, $payout->expected()->subtract($payout->deposited));

        $kept = array_values(array_filter($postings, static fn (Posting $posting): bool => !$posting->amount->isZero()));

        return JournalEntry::of($payout->depositedOn, $payout->reference, \sprintf('Payout %s', $payout->reference), $kept);
    }
}
