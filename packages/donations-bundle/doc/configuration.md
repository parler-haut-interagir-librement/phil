# Configuration

The bundle's configuration lives under `phil_donations`:

```yaml
# config/packages/phil_donations.yaml
phil_donations:
    enabled: true
    connection: default
    tax_category: donation
    tip_tax_category: platform_tip
    subscriptions: true
    donors: App\Donation\AccountDonors
    emails:
        from: 'Example Foundation <donations@example.org>'
        thank_you: true
        tribute_notice: true
    funds:
        general:
            title: Fonds général
            currency: CAD
            minimum: '5.00'
            maximum: '10000.00'
            suggested: ['25.00', '50.00', '100.00']
            monthly: true
            tips: [5, 10, 15]
            goal:
                basis: annual_budget
                starting: '1200.00'
                steps:
                    budget: '30000.00'
                    stretch: '45000.00'
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `connection` | `default` | The DBAL connection of the tables of the gifts and pledges. |
| `tax_category` | `donation` | The tax category of a gift, which the tax rate resolver of commerce maps to no tax. |
| `tip_tax_category` | `platform_tip` | The tax category of a tip to the platform. |
| `subscriptions` | `true` | Leaves the monthly charges of new pledges to `phil/commerce-subscription-bundle` when it is registered; see [Usage](usage.md#monthly-pledges). |
| `donors` | none | The service, a `DonorDirectory`, that knows who made a gift; without it, no thank-you and no tax receipt. |
| `emails.from` | none | The sender of the mails, `Name <address>`; the headers of the Mailer when none. |
| `emails.thank_you` | `true` | Thanks the donor of each gift. |
| `emails.tribute_notice` | `true` | Tells the person the donor names of a gift made in someone's name. |
| `tax_receipts` | disabled | The official tax receipts; see below. |
| `funds` | none | The funds donors give to, by identifier; see below. |

## Funds

A fund's identifier is a lowercase letter or digit, then up to 63 lowercase letters, digits, `-` or `_`. Amounts are
decimals of the fund's currency, quoted or not: `'25.00'`, `25`.

| Option | Default | What it does |
|---|---|---|
| `title` | required | What the fund is, as a donor reads it; 1 to 200 characters. |
| `currency` | required | The ISO 4217 code of the one currency of its gifts. |
| `minimum` | required | The smallest gift, one minor unit or more. |
| `maximum` | required | The largest gift, at most a trillion in the currency's units. |
| `suggested` | none | Up to eight amounts offered as buttons, rising, within the bounds. |
| `monthly` | `true` | Whether a donor may start to give every month; the pledges already open go on. |
| `tips` | none | Up to five percentages of the gift, from 1 to 30, rising, suggested after zero as a tip to the platform; none offers no tip. |
| `goal` | none | What the fund aims to raise; see below. |

## Goals

| Option | Default | What it does |
|---|---|---|
| `goal.basis` | `balance` | `balance`: every gift since the fund opened; `annual_budget`: the one-time gifts of the last twelve months and twelve months of each active pledge. |
| `goal.starting` | `0` | An amount raised elsewhere, counted from the start. |
| `goal.steps` | required | Each amount to reach, by identifier — a milestone identifier of `phil/milestones` —, at least one. |

A fund the configuration gets wrong — a minimum above the maximum, an unknown currency, an amount finer than the
currency counts — stops the container from building, with the reason.

## Tax receipts

They need `phil/receipt-email`, `symfony/messenger` and `donors`; see [What follows a gift](follow-ups.md#tax-receipts).

| Option | Default | What it does |
|---|---|---|
| `tax_receipts.enabled` | `false`; `true` once another of these options is given | Issues the receipts. |
| `tax_receipts.period` | `gift` | `gift`: one receipt for each gift, as it comes; `year`: one for the gifts of a year, asked for by `phil:donations:tax-receipts`. |
| `tax_receipts.funds` | all | The funds whose gifts have a receipt; one that `funds` does not configure stops the container from building. |
| `tax_receipts.attach_pdf` | `false` | Attaches the PDF of the receipt to its mail. |
| `tax_receipts.charity.name` | required | The name of the charity. |
| `tax_receipts.charity.address` | required | The lines of its address, at least one. |
| `tax_receipts.charity.registration_number` | required | Nine digits, `RR` and four digits, as `123456789 RR 0001`. |
| `tax_receipts.charity.issued_in` | required | The city, town or municipality where the receipts are issued. |
| `tax_receipts.charity.signatory` | required | Who signs for the charity. |
| `tax_receipts.charity.time_zone` | required | The time zone the day and the year of a gift are read in, as `America/Toronto`. |

## Words

The lines, their options and the mails take their words from the translation domain `phil_donations`, in English and in
French. Change one in the application's own `translations/phil_donations.en.php`: `line.*` for the lines, `option.*` for
their options, `mail.*` for the mails. `%fund%` is the title of the fund.
