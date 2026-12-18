# Usage

`Phil\InvoicingBundle\Application\InvoiceDesk`, from the container, does what the application does with invoices.
Each change reads the invoice, changes it and saves it in one transaction of the store, and returns it.

## Drafting

```php
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Tax\TaxRate;

$cad = Currency::of('CAD');
$rates = [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('QST', '9.975')];

$invoice = $desk->draft(Customer::of('C-42', 'Ann Example', 'ann@example.org', ['1 Main Street', 'Québec QC']), $cad);
$desk->addLine($invoice->id, InvoiceLine::of('Consulting, November', 12, Money::of(9_500, $cad), $rates));
$desk->addLine($invoice->id, InvoiceLine::of('Loyalty discount', 1, Money::of(-5_000, $cad), $rates));
$desk->removeLine($invoice->id, 1);
```

- **The customer is copied** onto the invoice: a later change of name or address never reaches it.
- **A line** has a description of up to 500 characters, a quantity of 1 to 1 000 000, a unit price before taxes —
  negative for a discount — and its rates, each code once. Each tax is rounded on its line; `taxes()` sums them by code.
- **A draft holds up to 500 lines**, in one currency.

### Who a line is sold for

A line sold for someone else than the seller — a consignor's copy, an agent's product — names them, with the rule
agreed with them for that line:

```php
use Phil\InvoicingBundle\Domain\ValueObject\Beneficiary;

$desk->addLine($invoice->id, InvoiceLine::of('Carcassonne', 1, Money::of(4_000, $cad), $rates, Beneficiary::of('artisan-bo', 'commission 300000 ppm')));
```

The payee holds 1 to 64 characters and the rule 1 to 200, both on one line, trimmed, as the application writes them.
The invoice keeps them on the line and changes nothing of its totals: what the seller pays each beneficiary back is
worked out from their own lines, never from the invoice as a whole. A line without one is stored as before.

## Issuing and sending

```php
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;

$issued = $desk->issue($invoice->id);                         // the configured terms
$issued = $desk->issue($invoice->id, PaymentTerms::of(30, '2', 10)); // or its own

$issued->number();        // "INV-00000001"
$issued->dueOn();         // 30 days after today
$issued->discountUntil(); // 10 days after today, or null
$desk->send($invoice->id);
```

- **Issuing takes the next number** of the series `invoice` of the document register, inside the transaction that
  saves the invoice: a rolled-back issue gives its number back.
- **An invoice is issued with one line or more, for an amount above zero**, and never edited after.
- **`send()` hands an issued invoice to the `InvoiceSender`**; sending it again sends a copy. A draft is never sent.

## Payments

```php
$desk->recordPayment($invoice->id, 'ch_3Q1x', Money::of(50_000, $cad), 'card');
$desk->recordPayment($invoice->id, 'TRF-0042', Money::of(81_072, $cad), 'transfer', new DateTimeImmutable('2026-12-20'));

$invoice = $desk->get($invoice->id);
$invoice->balance();  // what is still owed
$invoice->status();   // InvoiceStatus::Paid once the balance is zero
```

- **A payment is above zero and at most the balance**; its reference, as the processor or the bank gives it, is taken
  once per invoice, so that a webhook delivered twice records it once.
- **Its day** is the day it was received, today by default.
- **The payment that brings the balance to zero settles the invoice**: `Paid`, never changed again.

### The early payment discount

With terms of "2 % 10, net 30", a payment of the balance less 2 % of the total, received within 10 days of the issue,
settles the invoice; the discount is recorded as taken. `amountToSettleOn($day)` says what settles it on a day.

```php
$invoice->amountToSettleOn(new DateTimeImmutable('2026-12-08')); // the balance less the discount
$invoice->discountTaken();                                       // the discount, once taken
```

The discount is 2 % of the total, taxes included, rounded to the nearest cent. After its period, the balance is owed
in full.

## Voiding

```php
$desk->void($invoice->id, 'Billed to the wrong customer');
```

A draft, or an issued invoice nothing was paid on, is voided with its reason: its number stays used, and the invoice
stays readable. An invoice with payments is never voided: refund its payments first.

## Reminders

```php
$run = $desk->remind();

$run->reminded; // ["INV-00000003" => 1, ...]: number → step
$run->failed;   // ["INV-00000007" => "The mail server is down."]
```

- **Each overdue invoice gets one reminder per step** of `reminder_days`, counted from its due date; never two on one
  day, never after the last step. A run that missed days catches up with one reminder, not with every step missed.
- **A reminder is recorded once sent.** A sender that throws `InvoiceNotSent` leaves it unrecorded, and the next run
  tries it again.
- **A run reads up to 500 invoices**, the oldest due first.
