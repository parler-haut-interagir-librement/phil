# Usage

`Phil\InvoicingBundle\Application\InvoiceDesk`, from the container, does what the application does with invoices.
Each change locks the invoice, reads it, changes it and saves it in one transaction of the store, and returns it.

A change the database gives up for another one made at the same moment is run again, up to five times. `InvoiceBusy`
then says that nothing was changed: try again. Inside a transaction of your own, the database's exception reaches you,
and the whole transaction is yours to begin again.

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
- **Two payments at once are recorded one after the other.** The second is checked against what is left: above it,
  `InvalidInvoice` is thrown, and the money received is yours to give back.
- **Its day** is the day it was received, today by default.
- **The payment that brings the balance to zero settles the invoice**: `Paid`, never changed again.

Change an invoice through `InvoiceDesk`; your own code that calls `save()` reads it with `findForChange()` first, in the
same transaction.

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
- **Each invoice is read again just before its reminder.** One paid while its own reminder is being sent still gets it.
- **A run tries up to 500 reminders**, the oldest due first; an invoice that is due none does not count.

## Personal data

With phil/privacy-bundle 0.6.4 or later, a customer's invoices are part of their access and erasure requests, under the
module `invoicing`:

- **The export** gives each invoice with its lines, its payments and the days it was reminded of. It leaves out the
  beneficiary of a line, who is someone else.
- **The erasure** deletes the drafts, clears the email address of the invoices paid or void, and keeps the invoices
  issued, for the accounts.
- **An invoice still owed keeps its email address until it is paid or voided**, so that its reminders go out; the
  payment that settles it, or its void, then clears the address. There is nothing to run again.

An invoice issued keeps the customer's name and address: how long is for the law of your country to say, and the bundle
deletes none by itself. The invoices are found when their customer reference is the identifier your data requests use;
otherwise, write your own exporter and eraser, with `InvoiceRepository::ofCustomer()` and
`InvoiceDesk::forgetCustomer()`.
