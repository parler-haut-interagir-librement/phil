# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/donations-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.2-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

## 0.1.1-alpha - 2026-12-29

### Security

- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-subscription-bundle` before 0.6: on MySQL and MariaDB, the subscription of `Ann` was found
  for `ann`. Run its migration on MySQL and MariaDB.

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.1.0-alpha - 2026-12-26

### Added

- `Fund` and `ConfiguredFunds`: the funds of `phil_donations.funds`, their bounds in one currency, up to eight
  suggested amounts, monthly gifts, and `TipPolicy`, a tip to the platform suggested after zero, never preselected.
- `FundingGoal`, `GoalBasis` and `GoalStanding`: a balance or a year's budget, a starting amount raised elsewhere and
  steps that are the milestones of a `phil/milestones` goal; raised, target, percent, remaining, and the goal recalled
  in a message. `ProgressBar`: logarithmic below 30 %, then linear. `Goals` counts them from the stores.
- `DonationSellables`: a gift is a commerce line of type `donation`, sold at zero, its amount the donor's choice within
  the fund's bounds, with a tribute, a message private by default and anonymity as options; a tip is a line of type
  `donation_tip` under its own tax category. `DonationLine` reads and writes their identifiers.
- `DonationPurchases`: the gifts of an order recorded once it is paid, once, and `DonationReceived` dispatched; the
  first monthly gift opens its `Pledge`, a later charge moves it on. `DonationRefunds`: a refund taken off
  each gift of its order in proportion, tip included, and `DonationRefunded` dispatched.
- `Pledge` and `Pledges`: monthly pledges due on their day, the last day of a shorter month standing in, in the time
  zone of their start; the pledges due, pause without catching up, resume and cancellation.
- `DbalDonations`, `DbalPledges`, `DonationTables` and `SchemaListener`: the tables `phil_donation` and
  `phil_donation_pledge` through DBAL, added to the schema the ORM generates. `InMemoryDonations` and
  `InMemoryPledges`.
- `PledgeBilling` and `SubscriptionBilling`: the months of a pledge charged by `phil/commerce-subscription-bundle` when
  it is registered. The pledges open go on when their fund closes to monthly gifts.
- The mails that follow a gift, sent from a Messenger worker: the thank-you, with the goal recalled, and the notice of a
  gift made in someone's name, without the amount, its address dropped once sent. `DonorDirectory` says who the donors
  are.
- The official tax receipts of a registered charity through `phil/receipt-email`: one for each gift, or one for the
  gifts of a year, `tax_receipts.period`, asked for by `phil:donations:tax-receipts`.
- `DonationPaymentReceipts`: the payment receipts sent by e-mail leave out the message, the name a gift is made in and
  the address to tell of it.
- A web address is refused in the name a gift is made in, which goes to a third party.
- On MySQL and MariaDB, the identifiers compare byte by byte: the orders `A-1` and `a-1` are two gifts.
- The access and erasure requests of `phil/privacy-bundle`, and the retention of the addresses to tell of a gift.
- The words of the lines, their options and the mails in the translation domain `phil_donations`, in English and French.
- `DonationRefused`, every refusal with its reason.
- The fuzz target `donation-line`.
- The Flex recipe, which registers the bundle.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
- Requires `phil/ddd-bundle` 0.5 and `phil/ddd` 0.1, the shared vocabulary of the bundles with a Domain layer:
  `DonationRefused` implements `Phil\Ddd\Exception\DomainError`, and `DonationReceived` implements
  `Phil\Ddd\Event\DomainEvent`, with the time of the gift, `$receivedAt`.
