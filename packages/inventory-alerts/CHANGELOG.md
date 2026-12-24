# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/inventory-alerts` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `LowStockDigest::key()`, the same for the same alerts at the same location, for a queue that drops duplicates.
- How long the subscriptions of a wave are reserved, the last argument of `SubscriberAlerts`: 600 seconds by default.

### Changed

- **Break.** `Contract\SubscriptionStore` gains `reserve()` and `release()`. In an application's adapter, add a nullable
  `reserved_until` column, write it with a conditional `UPDATE`, leave it as it is in `save()`, and empty it in
  `markNotified()`.
- **Break.** In `Contract\LowStockStateStore`, `change()` replaces `remember()` and `forget()`: it writes the new
  situation only if the one kept is still the one that was read, and says whether it did.
  [Extension points](doc/extension-points.md) shows both methods.

### Security

- Two calls at once no longer send the same alert twice. `SubscriberAlerts` and `LowStockMonitor` read what to tell, sent
  it, then marked it: a second call in between told the same subscribers and the same staff again. Each now takes its
  alerts in the store before it sends them, and gives them back when the notifier fails.

## 0.1.4-alpha - 2026-12-16

### Security

- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-11

### Added

- Alerts only about a SKU on sale: given the new port `Contract\SellableSkus` as its fourth argument,
  `SubscriberAlerts` tells nobody about a SKU the catalogue does not offer — hidden, withdrawn or not orderable —, and
  its subscriptions stay active until the application calls again once the SKU is offered. Without it, every SKU is
  taken as on sale, as before.
- The locale of a subscription, the language its alert is written in: `Subscription::$locale`, a language tag of at
  most 35 characters such as `fr` or `fr-CA`, given to `Subscriptions::subscribeBackInStock()` and
  `subscribePriceDrop()`. Subscribing again takes the locale of the new request when one is given, and keeps the place.

### Changed

- A `SubscriptionStore` keeps the locale of each subscription, a nullable column of up to 35 characters; a
  subscription made before has none, and its alert is written in the shop's default language.

## 0.1.2-alpha - 2026-12-08

### Changed

- `Subscription::newId()` gives a UUID v7 from `symfony/uid`, now required, in lowercase RFC 9562 form (36
  characters, ordered by subscription time) instead of 32 random hexadecimal characters; a `SubscriptionStore` keeps
  36 characters. A subscription made before keeps its 32 characters, still accepted, and so are the unsubscription
  links already sent; `Subscription::ID` gives the pattern of both.

## 0.1.1-alpha - 2026-11-25

### Changed

- The parameter of `UnsubscribeTokens::__construct()` is named `$signingKey`, a key of its own and never the
  application secret: a call that names it `secret:` names it `signingKey:`.

## 0.1.0-alpha - 2026-11-24

### Added

- `StockLevel` and `StockMovement`: the units on hand, reserved and on order of a SKU at a location, the available
  units and the inventory position; a change of the stock by its identifier.
- `DemandHistory` and `ServiceLevel`: the mean, sample standard deviation and maximum of 1 to 3,660 periods of
  demand; a service level from 50 % to 99.99 % and its normal quantile, within about 1e-9.
- `SafetyStock`, `ReorderPoint` and `EconomicOrderQuantity`: the safety stock by the simple method (worst case less
  average case) or the statistical method (z × √(lead time × σ(demand)² + demand² × σ(lead time)²)), the reorder
  point, and the economic order quantity from costs the application supplies, all in whole units rounded up, a pack
  size respected.
- `ReplenishmentRule`, `ReplenishmentPlanner`, `PurchaseProposal`, `ProposalLine` and `ProposalState`: min/max and
  fixed-quantity rules on the inventory position; one proposed purchase order per supplier, lines sorted by location
  then SKU, at most 100,000 rules a call; lines changed, then approved or rejected by a person, never ordered by the
  library.
- `LowStockMonitor`, `LowStockDigest`, `LowStockAlert` and `LowStockSituation`: low and out-of-stock alerts at the
  threshold of each location, grouped by location, linked to the movement that raised them, told again only when the
  situation changes, remembered once their digest is sent; at most 10,000 movements a call.
- `Subscriptions`, `Subscription`, `SubscriptionKind`, `Price` and `UnsubscribeTokens`: explicit back-in-stock and
  price-drop subscriptions, one active per address, SKU and kind; one-click unsubscription by a token signed with a
  keyed SHA-256 hash, which deletes the subscription; notified subscriptions purged.
- `SubscriberAlerts`, `Wave` and `WavePolicy`: alerts sent by waves in the order of subscription, sized by the units
  back in stock between a minimum and a maximum, or to the subscribers whose price threshold is reached; each
  subscription ended once its wave is sent; no quantity left in an alert.
- The ports `StockLevelSource`, `LowStockThresholds`, `LowStockStateStore`, `StaffNotifier`, `SubscriptionStore` and
  `SubscriberNotifier`, and the exceptions `InventoryAlertsException`, `InvalidInput` and `ProposalAlreadyDecided`.
- The benchmark of the purchase proposals and the low-stock check on 10,000 SKUs and locations, and the property
  tests of the reorder point and the economic order quantity.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`.
