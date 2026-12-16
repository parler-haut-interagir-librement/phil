<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommercePosBundle\Domain\Model\RegisterSale;
use Phil\CommercePosBundle\Domain\Model\SessionPayment;
use Phil\CommercePosBundle\Domain\Receipt\ReceiptWidth;
use Phil\CommercePosBundle\Domain\Repository\RegisterSaleRepository;
use Phil\Money\Money;

/**
 * The receipt of a register sale as plain text for a thermal printer, 32 or 48 columns wide: each item with its
 * options, discounts and note, the subtotal, what is added to the order, the taxes, the total, the payments, and what
 * the customer saved. An amount is never cut: a long description wraps on the lines below it, and the amount stays on
 * its first line.
 *
 * The text is Unicode; the application encodes it for its printer's code page — ESC/POS or another — and checks
 * the accents on each model.
 */
final readonly class ThermalReceipt
{
    public function __construct(
        private RegisterSaleRepository $sales,
        private LineNotes $notes,
        private ReceiptWording $wording = new ReceiptWording(),
    ) {
    }

    /**
     * @param list<string>    $header the store's lines, centred: its name, address, the date
     * @param CashTender|null $tender the cash just taken, to print its rounding, what was handed over and the change
     *
     * @return list<string> the receipt's lines, none wider than the roll
     */
    public function lines(Order $order, RegisterSale $sale, ReceiptWidth $width, array $header = [], ?CashTender $tender = null): array
    {
        $columns = $width->value;
        $rule = str_repeat('-', $columns);
        $lines = [];

        foreach ($header as $text) {
            foreach ($this->wrap($text, $columns) as $part) {
                $lines[] = $this->centred($part, $columns);
            }
        }

        array_push($lines, ...$this->row($this->wording->order.' '.$order->number, '', $columns));
        $lines[] = $rule;
        [$items, $subtotal] = $this->items($order, $columns);
        array_push($lines, ...$items);
        $lines[] = $rule;
        array_push($lines, ...$this->row($this->wording->subtotal, $this->amount($subtotal), $columns));

        foreach ($order->adjustments() as $adjustment) {
            if (null === $adjustment->line && $this->addsToItems($adjustment)) {
                array_push($lines, ...$this->row($adjustment->label, $this->amount($adjustment->amount), $columns));
            }
        }

        foreach ($this->taxes($order, false) as $label => $amount) {
            array_push($lines, ...$this->row($label, $this->amount($amount), $columns));
        }

        array_push($lines, ...$this->row(\sprintf('%s %s', $this->wording->total, $order->currency->code), $this->amount($order->total()), $columns));

        foreach ($this->taxes($order, true) as $label => $amount) {
            array_push($lines, ...$this->row($this->wording->included.' '.$label, $this->amount($amount), $columns));
        }

        array_push($lines, $rule, ...$this->paid($order, $sale, $columns, $tender));

        if ($sale->savings()->isPositive()) {
            array_push($lines, $rule, ...$this->row($this->wording->youSave, $this->amount($sale->savings()), $columns));
        }

        return $lines;
    }

    /**
     * The receipt's lines joined, each ended by a line feed, as a printer takes them.
     *
     * @param list<string> $header
     */
    public function text(Order $order, RegisterSale $sale, ReceiptWidth $width, array $header = [], ?CashTender $tender = null): string
    {
        return implode('', array_map(static fn (string $line): string => $line."\n", $this->lines($order, $sale, $width, $header, $tender)));
    }

    /**
     * Each item with its options, discounts and note, and what they come to.
     *
     * @return array{list<string>, Money}
     */
    private function items(Order $order, int $columns): array
    {
        $lines = [];
        $byLine = $order->adjustmentsByLine();
        $notes = $this->notes->of($order);
        $subtotal = $order->itemsTotal();

        foreach ($order->lines() as $line) {
            $reference = $line->reference->value();
            array_push($lines, ...$this->row($line->description, $this->amount($line->subtotal()), $columns));

            if ($line->quantity > 1) {
                array_push($lines, ...$this->row(\sprintf('%d x %s', $line->quantity, $this->amount($line->unitPrice)), '', $columns, 2));
            }

            foreach ($byLine[$reference] ?? [] as $adjustment) {
                if ($this->addsToItems($adjustment)) {
                    $subtotal = $subtotal->add($adjustment->amount);
                    array_push($lines, ...$this->row($adjustment->label, $this->amount($adjustment->amount), $columns, 2));
                }
            }

            if (isset($notes[$reference])) {
                array_push($lines, ...$this->row('* '.$notes[$reference], '', $columns, 2));
            }
        }

        return [$lines, $subtotal];
    }

    /**
     * The payments the session took for the order, and the cash just handed over.
     *
     * @return list<string>
     */
    private function paid(Order $order, RegisterSale $sale, int $columns, ?CashTender $tender): array
    {
        $lines = [];

        foreach ($this->sales->paymentsOf($sale->session) as $payment) {
            if ($payment->orderNumber === $order->number) {
                array_push($lines, ...$this->payment($payment, $columns));
            }
        }

        if ($tender instanceof CashTender) {
            $rounding = $tender->due->subtract($tender->payment->amount);

            if (!$rounding->isZero()) {
                array_push($lines, ...$this->row($this->wording->rounding, $this->amount($rounding), $columns));
            }

            array_push(
                $lines,
                ...$this->row($this->wording->tendered, $this->amount($tender->tendered), $columns),
                ...$this->row($this->wording->change, $this->amount($tender->change), $columns),
            );
        }

        return $lines;
    }

    /**
     * What the items cost beyond their prices — options, discounts —: taxes and neutral adjustments are not.
     */
    private function addsToItems(Adjustment $adjustment): bool
    {
        return !$adjustment->neutral && AdjustmentType::Tax !== $adjustment->type;
    }

    /**
     * The taxes added to the total, or those the prices include, summed by label in the order they first come.
     *
     * @return array<string, Money>
     */
    private function taxes(Order $order, bool $included): array
    {
        $taxes = [];

        foreach ($order->adjustments(AdjustmentType::Tax) as $tax) {
            if ($tax->neutral === $included) {
                $taxes[$tax->label] = isset($taxes[$tax->label]) ? $taxes[$tax->label]->add($tax->amount) : $tax->amount;
            }
        }

        return $taxes;
    }

    /**
     * @return list<string>
     */
    private function payment(SessionPayment $payment, int $columns): array
    {
        return $this->row($this->wording->method($payment->method), $this->amount($payment->amount), $columns);
    }

    /**
     * A text on the left and an amount on the right of its first line; the text wraps within what the amount leaves,
     * its next lines indented like the first.
     *
     * @return list<string>
     */
    private function row(string $text, string $amount, int $columns, int $indent = 0): array
    {
        $room = $columns - $indent - ('' === $amount ? 0 : \strlen($amount) + 1);
        $rows = [];

        foreach ($this->wrap($text, $room) as $index => $part) {
            $left = str_repeat(' ', $indent).$part;
            $rows[] = 0 === $index && '' !== $amount ? $this->padded($left, $columns - \strlen($amount)).$amount : $left;
        }

        return $rows;
    }

    /**
     * Breaks a text at its spaces into parts of at most a width; a word wider than it is cut.
     *
     * @return non-empty-list<string>
     */
    private function wrap(string $text, int $width): array
    {
        $parts = [];
        $current = '';

        // Every text reaches the printer as it is: an ESC or GS from a product name or a label would be an ESC/POS
        // command, opening the cash drawer or cutting the roll, and a line feed would break the width of the roll.
        foreach (explode(' ', (string) preg_replace('/\p{Cc}/u', ' ', mb_scrub($text, 'UTF-8'))) as $word) {
            if ('' === $word) {
                continue;
            }

            while (mb_strlen($word) > $width) {
                if ('' !== $current) {
                    $parts[] = $current;
                    $current = '';
                }

                $parts[] = mb_substr($word, 0, $width);
                $word = mb_substr($word, $width);
            }

            if ('' === $current) {
                $current = $word;
            } elseif (mb_strlen($current) + 1 + mb_strlen($word) <= $width) {
                $current .= ' '.$word;
            } else {
                $parts[] = $current;
                $current = $word;
            }
        }

        $parts[] = $current;

        return $parts;
    }

    private function padded(string $text, int $width): string
    {
        return $text.str_repeat(' ', $width - mb_strlen($text));
    }

    private function centred(string $text, int $columns): string
    {
        return str_repeat(' ', intdiv($columns - mb_strlen($text), 2)).$text;
    }

    private function amount(Money $amount): string
    {
        return str_replace('.', $this->wording->decimalSeparator, $amount->toDecimal());
    }
}
