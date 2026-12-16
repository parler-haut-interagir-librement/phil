# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/expense-split` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.

## 0.1.0-alpha - 2026-12-11

### Added

- `Group`: members, expenses and settlements in one currency, always valid — every expense paid and shared by
  members and costing the group in its currency, every settlement between members, each id once —; 200 members,
  10 000 expenses and 10 000 settlements at most. A member leaves only before anything involves them.
- `Split` and `SplitMethod`: an expense shared equally, by shares, by percentages to the hundredth or by exact amounts,
  always to the unit, the units left over going to the shares rounded down the most; `Share`.
- `Expense`: paid by one member on a day, above zero and at most ten billion units; its cost to the group, its shares,
  its receipt shown only to the members it involves.
- `ExchangeRate`: an expense in another currency keeps its amount as paid and the rate of its day, converted half away
  from zero.
- `Dispute`: a member an expense involves disputes it; until it is resolved, it counts in no balance.
- `Statement`: what a member paid, owes, sent, received and has in dispute, and their balance; the balances of a group
  add up to zero.
- `Settlement`, `SettlementPlan` and `Transfer`: reimbursements recorded, never made by the library; the greedy plan
  that evens every balance in n − 1 reimbursements at most.
- `SecretLink`: a group opened by a link of 256 random bits, without an account, only its SHA-256 stored and compared
  in constant time.
- `GroupJson`: the stored form of a group, strict, each error with its place; 8 MiB at most, refused before it is read.
- `ExpenseSplitException`, `InvalidGroup`, which names the place, and `UnknownEntry`.
- The fuzz target `expense-split-json`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
