# phil/expenses-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/expenses-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/expenses-bundle)

**Expense claims for Symfony: reimbursements or invoices under a policy shown to every requester, private receipts,
mileage and recoverable taxes, approved by someone other than the requester, twice above a threshold, paid, repeated,
and published as public amounts.**

phil/expenses-bundle lets the members of an organization claim what they spent for it — a train ticket, a lunch with a
speaker, a drive to an event — or bring a supplier's invoice to be paid. A claim is written as a draft of lines, each
in a category of the organization's policy: an amount spent, from which the recoverable taxes it includes are taken
out at the rates the category names, or a distance driven at the rate the organization publishes. Receipts and
invoices stay in the application's private storage; a claim refers to them.

The policy is a text every requester reads before submitting, and rules checked at submission: a receipt above a
threshold, a limit by category, the invoice attached. A claim that breaks it is refused with every violation, to show
the requester; a claim submitted keeps the SHA-256 of the policy's text it was submitted under.

Nobody approves, rejects, returns or pays a claim they made, and above a threshold a claim needs two approvals from
two different people. A reviewer may return a claim to its draft with what to change. Every step is written in the
claim's journal, with who took it, and dispatched as an event: the approval carries the amounts net of taxes by
account of the chart of accounts, and the taxes to claim back, for the books.

A claim may repeat every few months — a rent, a subscription —: a daily command drafts the next one, dated on the
occurrence, for its requester to complete with the period's receipts. The public ledger gives, for a period, the
approved claims as anyone may read them: a title, a total and the share of each category, never who asked, who was
paid, nor a receipt.

Who may review or pay is the application's to decide, with its own roles; the bundle refuses only what no role
allows.

It is a Symfony bundle; with DoctrineBundle, claims, lines, receipts and journals are mapped on their domain models
and stored.

## Status

| Part | State |
|---|---|
| The policy: its text and hash, categories with an account, taxes and a limit, thresholds, mileage rate | Implemented and tested |
| Claims of reimbursement or invoice, lines spent or driven, receipts referred to | Implemented and tested |
| Recoverable taxes taken out of each amount, mileage at the published rate rounded to the cent | Implemented and tested |
| The policy checked at submission, every violation given | Implemented and tested |
| Approval by someone other than the requester, twice by two people above a threshold | Implemented and tested |
| Rejection, return to the draft, withdrawal, payment with its reference | Implemented and tested |
| Repetition every 1 to 12 months, the next draft made by the daily command | Implemented and tested |
| The public ledger, without people nor receipts | Implemented and tested |
| Journal of every step, events for the application's mail and books | Implemented and tested |
| The claims in an access request of phil/privacy-bundle | Implemented and tested |
| Storage on Doctrine | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables, the daily command. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Expenses](doc/expenses.md) | Claims, the policy, receipts, reviews, repetitions, the public ledger. |
| [Extension points](doc/extension-points.md) | The services to replace, the events to listen to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how to run them. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\ExpensesBundle\PhilExpensesBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_expenses.yaml
phil_expenses:
    currency: CAD
    policy: |
        Claim within 60 days. Keep every receipt above 25 $.
    receipt_required_above: '25.00'
    second_approval_above: '1000.00'
    mileage: { rate: '0.70', unit: km }
    taxes: { GST: '5', QST: '9.975' }
    categories:
        meals: { label: Meals, account: '5100', taxes: [GST, QST], limit: '80.00' }
        travel: { label: Travel, account: '5200' }
```

```php
$claim = $expenses->draft(ClaimKind::Reimbursement, 'user-42', 'Conference in Québec', null, $now);
$expenses->addLine($claim->id, 'user-42', 'meals', $day, 'Dinner with the speaker', Money::ofDecimal('64.30', $cad));
$expenses->attachReceipt($claim->id, 'user-42', 1, new ReceiptFile('receipts/9f2c.jpeg', 'dinner.jpeg', 'image/jpeg'), $now);
$expenses->addMileage($claim->id, 'user-42', 'travel', $day, 'Montréal to Québec and back', Distance::read('512'));
$expenses->submit($claim->id, 'user-42', $now);   // ExpenseSubmitted
$expenses->approve($claim->id, 'user-7', $now);    // ExpenseApproved, by account
```

## Requirements

PHP 8.5 or later and Symfony 8.2 or later; Doctrine ORM 3.8 or later for the storage.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
