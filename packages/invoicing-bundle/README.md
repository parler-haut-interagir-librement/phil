# phil/invoicing-bundle

**Invoices outside the cart: numbered without gaps, due dates and early payment discounts, partial payments, voids and reminders.**

phil/invoicing-bundle is a Symfony bundle.

An invoice bills a customer for what the cart does not sell: a service, a contract, a quote accepted. It is drafted,
its lines added and removed, then issued: it takes the next number of its own series in the document register of
phil/commerce-bundle, without gaps, its date, its terms and its due date, and from then on never changes. Each line
carries its rates of phil/tax, rounded on the line, and the invoice sums each tax by its code.

Payments come in as they are received, each under the reference of the processor or the bank, which an invoice takes
once; one above the balance is refused. The payment that brings the balance to zero settles the invoice. Terms such as
"2 % 10, net 30" give a discount to the customer who settles within its period: the balance less the discount then
settles the invoice, and the discount is recorded as taken. An invoice nothing was paid on may be voided, its number
still used.

A daily run reminds customers of their overdue invoices, once per step of the policy — by default 1, 7 and 30 days
past the due date —, through the sender the application names. A reminder that fails is tried again on the next run.

## Status

| Part | State |
|---|---|
| `Invoice`: draft, lines, issue, payments, early payment discount, void, reminders, balance | Implemented and tested |
| `InvoiceLine`, `Customer`, `Payment`, `PaymentTerms` and `ReminderPolicy` | Implemented and tested |
| `InvoiceDesk`: what the application does with invoices, each change in one transaction | Implemented and tested |
| Numbers from the document register of phil/commerce-bundle, series `invoice` | Implemented and tested |
| Invoices kept by Doctrine DBAL, or in memory | Implemented and tested |
| `phil:invoicing:remind`, the daily reminders | Implemented and tested |
| A customer's invoices in their access and erasure requests, with phil/privacy-bundle | Implemented and tested |
| The PDF of an invoice and its email, by the application through `InvoiceSender` | Planned |
| A payment link for the balance, Factur-X, recurring invoices | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and the table to migrate. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | Drafting, issuing, payments, discounts, voids, reminders and personal data. |
| [Extension points](doc/extension-points.md) | The services to replace, the tags to add to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, its fuzz target and its mutation bar. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\InvoicingBundle\PhilInvoicingBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_invoicing.yaml
phil_invoicing:
    terms: { net_days: 30 }
    sender: App\Invoicing\MailedInvoices
```

```php
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\Money\Currency;
use Phil\Money\Money;

$invoice = $desk->draft(Customer::of('C-42', 'Ann Example', 'ann@example.org'), Currency::of('CAD'));
$desk->addLine($invoice->id, InvoiceLine::of('Consulting, November', 12, Money::of(9_500, Currency::of('CAD')), $rates));
$desk->issue($invoice->id);
$desk->send($invoice->id);
```

## Requirements

PHP 8.5 or later with `ext-filter`, `ext-json` and `ext-mbstring`, Symfony 8.2 or later, Doctrine DBAL 4.6 and
phil/commerce-bundle.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
