# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-payment-plans-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

## 0.2.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; an order refused because its number differs from another's by case
or accents only can open its plan. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01). On PostgreSQL, there
is nothing to run.

### Security

- The documentation charges the instalments through `OffSessionCharges` of `phil/commerce-bundle`: the task it showed
  could debit the card twice after a failure. Replace yours.
- On MySQL and MariaDB, the order `a-1` opens its plan after `A-1`, and is no longer looked up as it: the tables set no
  collation, so that they folded case and accents. `PaymentPlanTables::configure()` takes the platform, which the schema
  listener gives it, and the order numbers take the `utf8mb4_bin` collation.
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.
- On MySQL and MariaDB, a plan is never read nor changed under an order number that differs by final spaces only, which
  `utf8mb4_bin` ignores.

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.1.0-alpha - 2026-12-26

### Added

- `PlanTerms` and `ConfiguredTerms`: the terms of `phil_commerce_payment_plans.plans` — 2 to 24 instalments, an
  interval of days, weeks, months or years, a minimum order total taxes and shipping included, a deadline that caps
  the count, a correction period of 0 to 60 days —, read once so that terms the configuration gets wrong stop the
  container.
- `Instalment` and the schedule: the total split evenly, the cents left over on the first instalments, the same total
  always giving the same schedule; a month counted from the 31st falls on the last day of a shorter month without
  drifting.
- `PaymentPlan` and `PlanStatus`: the schedule and correction period copied when the plan opens, so a change to the
  terms reaches only later orders; instalments paid as the payments cover them, early payment, refunds, completion;
  declines, default after the correction period, cancellation.
- `PaymentPlans`: the terms offered for an order, the schedule previewed, the plan opened on a deferred sale of
  `phil/commerce-bundle` whose deposit is the first instalment, goods put aside and shipped only once settled; the
  plans due and their amount, declines, the lapse of plans past their correction period and cancellation, each
  releasing the goods.
- The events `PaymentPlanOpened`, `InstalmentPaid`, `InstalmentDeclined`, `PaymentPlanCompleted`,
  `PaymentPlanDefaulted` and `PaymentPlanCancelled`.
- `DbalPaymentPlans`, `PaymentPlanTables` and `SchemaListener`: the tables `phil_commerce_payment_plan` and
  `phil_commerce_payment_plan_instalment` through DBAL, added to the schema the ORM generates. `InMemoryPaymentPlans`
  for the store `memory`.
- `PaymentPlanRefused`, every refusal with its reason, and `PaymentPlanChanged`: a plan carries a version, and a copy read
  before another write is never stored over it.
- A write asks for a transaction, so that a plan and its deferred sale are kept together or not at all.
- `open()` takes the amounts the buyer accepted, and refuses a schedule that changed since; a total too small to put a cent
  in each instalment is not offered the plan.
- `PaymentPlans` implements the port `FrozenOrders` of `phil/commerce-bundle` 0.7.0, now required: from the opening of a
  plan until it completes, defaults or is cancelled, the core refuses every change of its order.
- `amountToCharge()` leaves out the payments under way, and `lapse()` waits for their outcome.
- An instalment a refund or a lost dispute makes due again has a whole correction period from then.
- The fuzz target `schedule`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`, without
  `roave/security-advisories`, Composer blocking vulnerable versions by itself.
- The Flex recipe `recipe/0.1`: the bundle registered and its configuration written.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
- Requires `phil/ddd-bundle` 0.5 and `phil/ddd` 0.1, the shared vocabulary of the bundles with a Domain layer:
  `PaymentPlanRefused` implements `Phil\Ddd\Exception\DomainError`, and the events implement
  `Phil\Ddd\Event\DomainEvent`.
