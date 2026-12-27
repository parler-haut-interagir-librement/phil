# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/trade-in-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.4-alpha.

### Security

- Requires `phil/commerce-stored-value-bundle` 0.4, and no longer accepts the versions before it, where, on MySQL and
  MariaDB, the store credit of `Ann` was spent by `ann`. Run its migration on MySQL and MariaDB.

## 0.1.3-alpha - 2026-12-26

### Security

- Requires `phil/commerce-stored-value-bundle` 0.3.1-alpha, its latest security release; earlier versions, which issued
  the gift cards of an order whose money had not come in, are no longer accepted.

## 0.1.2-alpha - 2026-12-22

### Changed

- Requires `phil/commerce-stored-value-bundle` 0.3, the minor version published on 2026-12-18, and no earlier one.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/commerce-stored-value-bundle` 0.2.5-alpha, its latest security release; earlier versions are no longer
  accepted.
- Requires `phil/commerce-stored-value-bundle` 0.2.6-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.0-alpha - 2026-12-11

### Added

- `TradeIn`: quoted for a seller in one currency, 1 to 200 lines, valid until a moment; inspected line by line, again
  until it is paid or declined; its offer in cash and in credit; paid in credit, or in cash to a seller whose identity
  was checked; declined with a reason. A trade-in of which nothing is accepted is declined, never paid.
- `TradeInLine`, `Item` and `Inspection`; `Condition`, from `New` to `Poor`; `TradeInStatus`, `PayoutMethod` and
  `IdentityPolicy`.
- `BuylistPrice`, a cash price above zero per item and condition with an optional limit of units; `CreditBonus`, 0 to
  100 % to the hundredth, rounded down; `Offer`; `SellerIdentity`.
- `Buylist`: set, read and remove prices, and the offer of one unit.
- `TradeInDesk`: quotes from the buylist, inspections that keep the quoted price while the quote is valid and never
  pay more than quoted for another condition, payments in credit or in cash, declines, each change in one transaction.
- `PurchaseRegister`: the paid trade-ins of a period whose seller's identity was checked.
- `CreditPayout`, with `StoreCreditPayout` on phil/commerce-stored-value-bundle under the key `trade-in:<id>`;
  `TradedInStock`, which the application implements; `TradeInTransactions`, with `DbalTransactions` and
  `ImmediateTransactions`.
- `TradeInRepository` and `BuylistRepository`, with `DbalTradeInRepository` and `DbalBuylistRepository` on the tables
  `phil_trade_in_trade_ins` and `phil_trade_in_buylist`, added to the schema the ORM generates by
  `TradeInSchemaListener`, and their memory twins; `TradeInDocument`, the JSON of a stored trade-in, read strictly.
- `TradeInExceptionInterface`, `InvalidTradeIn` and `TradeInNotFound`.
- The configuration `store`, `connection`, `credit_bonus_percent`, `quote_validity_days`, `identity_required` and
  `stock`.
- The fuzz target `trade-in-document`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
