<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\ReceiptEmail;

use Override;
use Phil\CommerceBundle\Domain\Repository\ReceiptRepository;
use Phil\CommerceBundle\Domain\ValueObject\OptionValue;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\DonationsBundle\Domain\Donation\DonationLine;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationSellables;
use Phil\ReceiptEmail\Application\Port\PaymentReceiptSource;
use Phil\ReceiptEmail\Domain\ValueObject\PaymentReceipt;
use Phil\ReceiptEmail\Domain\ValueObject\ReceiptLine;

/**
 * Leaves out of the payment receipts sent by phil/receipt-email what a donor wrote about someone else: the name a gift is
 * made in, the address to tell of it and the message. It wraps the application's source of the receipts of commerce; the
 * receipt that commerce keeps stays as it was issued.
 */
final readonly class DonationPaymentReceipts implements PaymentReceiptSource
{
    private const array HIDDEN = [DonationSellables::TRIBUTE_NAME, DonationSellables::TRIBUTE_NOTIFY, DonationSellables::MESSAGE];

    public function __construct(
        private PaymentReceiptSource $source,
        private ReceiptRepository $receipts,
    ) {
    }

    #[Override]
    public function find(string $number): ?PaymentReceipt
    {
        $receipt = $this->source->find($number);

        if (!$receipt instanceof PaymentReceipt) {
            return null;
        }

        $hidden = array_merge(...array_map($this->hidden(...), $this->receipts->find($number)?->lines() ?? []));

        if ([] === $hidden) {
            return $receipt;
        }

        return PaymentReceipt::of(
            $receipt->document,
            $receipt->number,
            $receipt->orderNumber,
            $receipt->creditedReceipt,
            $receipt->issuedAt,
            $receipt->issuer,
            $receipt->taxNumbers,
            array_map(static fn (ReceiptLine $line): ReceiptLine => ReceiptLine::of(
                $line->description,
                $line->quantity,
                $line->unitPrice,
                $line->amount,
                $line->taxes,
                array_values(array_diff($line->options, $hidden)),
                $line->pending,
            ), $receipt->lines),
            $receipt->charges,
            $receipt->taxes,
            $receipt->itemsTotal,
            $receipt->total,
        );
    }

    /**
     * @return list<string> the options of a gift's line to leave out, as the receipt writes them
     */
    private function hidden(OrderLine $line): array
    {
        if (DonationLine::TYPE !== $line->reference->type) {
            return [];
        }

        $written = [];

        foreach (self::HIDDEN as $code) {
            $option = $line->configuration->value($code);

            if ($option instanceof OptionValue) {
                $written[] = ($option->label ?? $code).': '.$option->shown();
            }
        }

        return $written;
    }
}
