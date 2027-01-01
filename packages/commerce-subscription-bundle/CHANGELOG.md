# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-subscription-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.1-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.
- The development requirements accept `phil/benefit-deliverables` 0.4, the minor version its main branch opens, as well
  as 0.2 and 0.3.

### Fixed

- An offer's name longer than 255 characters and a tax category longer than 64 are refused: they reached the column,
  which the database refused with an error, or MySQL cut without a sign outside its strict mode.
- A subscriber's name is counted in characters, as the column counts it: 200 accented letters were refused. The bundle
  now requires `ext-mbstring`.

## 0.6.0-alpha - 2026-12-29

### Security

- **Migration.** An order left unpaid no longer keeps the access open for ever: a subscriber who left the payment page
  of a renewal, or of a change of tier asked the day before, stayed active without ever paying. `sweep()` now counts a
  renewal unpaid for `unpaid_after_days` (7 by default) as a failed payment — the subscription falls past due, told by
  `SubscriptionPaymentFailed` —, drops a change of tier left unpaid as long, and ends a subscription past due for
  `end_past_due_after_days` (30 by default). The column `unpaid_since` is added; the subscriptions already waiting
  start their delay at the first sweep, and those past due for longer than `end_past_due_after_days` end at it. A
  subscription, pending ones included, whose payment holds money, or whose charge without the buyer has no outcome yet,
  is never ended over. See [An order left unpaid](doc/subscriptions.md#an-order-left-unpaid).
- **Migration.** On MySQL and MariaDB, `ann` no longer holds the subscription of `Ann`, nor her seat, and erasing the
  delivery addresses of one no longer erases those of the other: `BinaryKeysListener` gives the identifiers of people
  the `utf8mb4_bin` collation, and the repositories tell apart two subscribers that differ by a trailing space. See
  [Upgrading to 0.6](doc/installation.md#upgrading-to-06).
- **Migration.** On MySQL and MariaDB, the delivery address of the order `A-1` is no longer found for `a-1`:
  `order_number` and `awaited_order` take the same collation, in the same migration.
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.

### Changed

- `SubscriptionRepository` gains `unpaidSince()`, which a repository of the application's own implements.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- The development requirements accept `phil/benefit-deliverables` 0.3, the minor version its main branch opens, as well
  as 0.2.

### Fixed

- The tables can be created on MySQL, which refused the default of the JSON column `dunning` (error 1101):
  `OfferJsonDefaultListener` leaves it out there. MariaDB, PostgreSQL and SQLite keep it.

## 0.5.0-alpha - 2026-12-26

### Added

- `Infrastructure\BenefitDeliverables\SubscriberAddresses`: with `phil/benefit-deliverables` installed, the shipping
  exports of the benefits read the address each member's subscription ships to, through its port
  `DeliveryAddressProvider`. Of several subscriptions with an address, the newest that grants access answers, or the
  newest when none does. An application's own `DeliveryAddressProvider` service replaces it.

### Changed

- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- A gift of several periods no longer moves to a higher tier for the price of one: `Subscriptions::changeNow()` charged
  and credited a single period, while the new tier lasted for all those paid. Before the last period paid starts, it now
  throws `SubscriptionRefused`, towards any tier; to a tier of another period, the other periods paid were lost. An
  application that offers the change to the holder of a gift catches the exception and offers `changeTo()`, which waits
  for the renewal.

## 0.4.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

## 0.3.4-alpha - 2026-12-16

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.3-alpha - 2026-12-15

### Added

- Events of a subscription's life, dispatched by their class when `Subscriptions`, `Gifts` and `PriceIncreases` are
  given an event dispatcher — the bundle gives them `event_dispatcher` when there is one: `SubscriptionStarted`, with
  the state it starts in; `SubscriptionRenewed`, for each period added, paid or free, the first one too;
  `SubscriptionPaymentFailed`, with the failures since the last payment; `SubscriptionEnded`, with its
  `SubscriptionEnding` — cancelled, payment failed, abandoned. Each is a `SubscriptionEvent`, ddd-bundle's
  `DomainEvent`, carrying identifiers only. `symfony/event-dispatcher-contracts` is required.

### Changed

- Accepts `phil/ddd-bundle` 0.4, the minor version its main branch opens, as well as 0.3.
- Accepts `phil/money` 0.2, the minor version its main branch opens, as well as 0.1.

### Security

- Requires `phil/commerce-bundle` 0.5.7-alpha, released beside this version, which requires the security release of
  `phil/safe-http`; earlier versions are no longer accepted.

## 0.3.2-alpha - 2026-12-11

### Added

- Price increases told ahead, `PriceIncreases`: `announce()` reprices an offer for new subscribers at once, while each
  subscription renewing at it keeps the price it pays until its subscriber is told and the increase applies to them;
  `spareCurrentSubscribers()` lets them keep it for good. `awaitingNotice()` lists who is owed a notice, `noticeFor()`
  draws up its `PriceNotice` — both prices, when the new one applies, until when to refuse it —, `noticeSent()` records
  it, and `refuse()` cancels the subscription at the end of its paid period. The new price applies once the announced
  moment has come and `price_increases.minimum_notice_days` have passed since the notice; never told, a subscriber
  never pays it. The defaults follow section 11.2 of Québec's Consumer Protection Act: a notice 30 to 90 days ahead,
  30 days after the increase to refuse it.
- `Subscription::renewalPrice()`, the price a renewal at an offer costs: the price kept through an increase of that
  offer, or the offer's when lower. The line `subscription:<id>` is sold at it.
- The port `Application\Contract\PriceIncreaseRepository` and its Doctrine adapter `DoctrinePriceIncreaseRepository`.
- The configuration `price_increases`: `minimum_notice_days`, `maximum_notice_days`, `refusal_days`.
- The columns `kept_price`, `kept_price_offer`, `price_increase_at`, `price_notice_owed`, `price_notice_at` and
  `price_rises_at` of `phil_commerce_subscription`, nullable or with a default: a migration adds them to an existing
  table without touching its rows.

## 0.3.1-alpha - 2026-12-08

### Security

- Requires `phil/address` 0.1.1-alpha, whose `DataImporter` no longer deletes the files a symbolic link points to;
  earlier versions are no longer accepted.
- Requires `phil/commerce-bundle` 0.5.5-alpha, whose payment webhook refuses a body declared too long before reading it,
  and whose messages no longer copy a client address; earlier versions are no longer accepted.

### Fixed

- The moments of the subscriptions, seats, gifts and delivery addresses, and the moments the purge compares, are stored
  in UTC (`datetime_utc_immutable`) and read back as the same instant: with `datetime_immutable` the wall time was kept
  and reread in the default timezone of PHP, so a moment taken in UTC came back hours off wherever that timezone is not
  UTC. The column stays a `DATETIME`; rows written before, by an application whose timezone is not UTC, hold its local
  time and are now read as UTC.

## 0.3.0-alpha - 2026-12-01

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.
- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- The schedule `phil_commerce_subscription_addresses` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_commerce_subscription_addresses` of Symfony 8.2, so
  that a worker that restarts resumes where the last one stopped, sends a missed run once, and runs under the lock
  `scheduler_phil_commerce_subscription_addresses` of `lock.factory` when that service exists. The application's own
  `scheduler.schedules.phil_commerce_subscription_addresses` passes over these options; the doc says how to share the
  pool and the lock between hosts. `delivery_addresses.lock_factory` names the lock of the command alone.
- `FeatureAccess`, `PurgeDeliveryAddressesHandler` and `phil:commerce-subscription:purge-addresses` given no clock read
  the global clock of `symfony/clock`, `Clock::get()`, which `ClockSensitiveTrait::mockTime()` freezes in a test.
  Requires `symfony/clock` 8.2.

### Removed

- The lock `DeliveryAddressSchedule` took from `delivery_addresses.lock_factory`, and its second argument: the schedule
  takes its lock from `scheduler.schedules.phil_commerce_subscription_addresses`.

### Security

- Requires `phil/commerce-bundle` 0.5.4-alpha, which bounds the body of a payment webhook it reads before the gateway
  verifies it, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.

## 0.2.1-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.2.0-alpha - 2026-11-24

### Added

- Delivery addresses: `DeliveryAddress`, a `phil/address` address with its delivery method and a telephone number in
  E.164 kept only when the method's carrier asks for one; `Subscription::shipTo()`, `deliveryAddress()`,
  `forgetDeliveryAddress()`, `shipped()` and `lastShippedAt()`, nullable columns `delivery_address` and
  `last_shipped_at`; `OrderAddress`, the copy frozen in each order, table `phil_commerce_subscription_order_address`;
  `DeliveryAddresses` (`change()`, `remove()`, `of()`, `ofOrder()`, `freeze()`, `shipped()`, `copiesOf()`, `erase()`,
  `purge()`), which `Subscriptions` receives to freeze the address of each order it places;
  `SubscriptionRefused::phoneRequired()`. See [Delivery addresses](doc/delivery-addresses.md).
- The ports `PhoneRequirement`, answered by `ConfiguredPhoneRequirement`, and `DeliveryAddressRepository`, with its
  Doctrine adapter; its `erase()` and `purge()` are idempotent.
- The erasure of the addresses 90 days after the last shipment: the key `delivery_addresses` (`retention_days`,
  `phone_required_methods`, `purge_batch`, `schedule`, `lock_factory`); the command
  `phil:commerce-subscription:purge-addresses`; the schedule `phil_commerce_subscription_addresses`, sending
  `PurgeDeliveryAddresses` to `PurgeDeliveryAddressesHandler`; both under the `lock.factory` service when it exists.
- `DeliveryAddressPrivacy`, the delivery addresses in the access and erasure requests of `phil/privacy-bundle`.

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8), and of each development requirement
  (`doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

### Fixed

- It requires `phil/commerce-bundle` 0.4, the version published on 2026-11-20, beside which its requirement of 0.2 or
  0.3 kept it from installing.

### Changed

- It requires `phil/commerce-bundle` 0.5, the minor released the same evening.

## 0.1.0-alpha - 2026-11-20

### Added

- `Offer`, `BillingPeriod` and `BillingUnit`: tiers of a family, periods counted from an anchor; `Offer::$seats`, the
  seats an organization's subscription counts, or `null` for every member.
- Dunning stages per offer: `DunningStage` (`full()`, `reduced()`, `cut()`), `DunningAccess`, `Offer::changeDunning()`,
  `dunningStages()` and `featuresPastDue()`, column `dunning`; every feature while the retries last without stages;
  `Subscription::pastDueSince()` and `daysPastDue()`, column `past_due_since`.
- `Subscription` and `SubscriptionState`: trials, renewal by an order of the core, dunning, cancellation at the end
  of the paid period, changes of tier at renewal; `SubscriptionRefused`. `Subscription::awaitsAnOrder()` and
  `abandon()`. A trial whose subscriber changes to a free tier becomes active when it ends. A subscription cancelled
  while its renewal's payment is in flight waits for that payment: paid, the period is granted and the subscription
  ends at its end; failed, it ends at once. A change of tier refuses a tier priced in another currency.
- Changes of tier at once with proration: `Subscriptions::changeNow()`, `Subscription::startImmediateChange()`,
  `awaitChangePayment()`, `abandonChange()`, `switchDuringTrial()`, `pendingChange()`, `periodStart()`,
  `periodAmount()`, `carriedCredit()` and `currency()`; `ImmediateChange`, the share of the time left by
  `Money::allocate()` in seconds; `ProrationOrderProcessor`, the core's `OrderProcessor`, whose `Proration`
  adjustments `proration:time`, `proration:credit` and `proration:carried` the core taxes with the line; `OrderedLine`;
  the credit a change does not use carried over to the next orders; a trial switching tier without an order; the day
  of the renewal renewing at the new tier; a lower tier at the next renewal unless `immediate_downgrades`; the failed
  payment of a change giving it up, never past due; `SubscriptionRefused::otherCurrency()` and `periodOver()`.
- Gifts: `Gift`, `GiftState`, `GiftRenewal`, `GiftRefused`, `Gifts` (`buy()`, `order()`, `paid()` returning a code
  shown once, `paymentFailed()`, `reissueCode()`, `cancel()`, `redeem()`), the reference type `gift`,
  `OfferSellables::GIFT_TYPE`; codes of 80 random bits in Crockford's base 32, stored as their SHA-256 and refused
  alike whatever the reason; `Subscription::fromGift()` and `payer()`, renewed at the buyer's charge or ended at its
  term; `StableIdentifier`, which refuses an email address for a buyer, a beneficiary or a member.
- Organizations: the port `Application\Contract\OrganizationMembership`, which `FeatureAccess` reads to open an
  organization's subscriptions to its members; `Seat`, `Seats` (`assign()`, `release()`, `holders()`), the earliest
  seats keeping their features when a tier counts fewer; `SubscriptionRefused::withoutSeats()` and `seatsTaken()`.
- `OfferSellables`, the core's `SellableResolver` for the type `offer`, and the reference type `subscription`,
  `OfferSellables::SUBSCRIPTION_TYPE`; a withdrawn offer is not sold to a cart, and its subscriptions keep renewing.
- `Subscriptions`: `order()` places a line `subscription:<id>`; `sweep()` takes a `refused` callable and a `limit`,
  goes on past a subscription it cannot handle, and ends a subscription whose first period was never paid after
  `abandon_pending_after_days`.
- `FeatureAccess`, which gives a subscription past due what its offer's dunning stages keep, on a PSR-20 clock, and
  reads a subscriber's features once, with those of their organizations, until `Subscriptions`, `Gifts` or `Seats`
  changes one of their subscriptions or seats, or the service is reset; `forget()`, which forgets an organization's
  members with it, and `reset()`, and the `kernel.reset` tag on the service.
- `OfferRepository`, with `findByCodes()`, which `FeatureAccess` reads the offers of a subscriber's subscriptions
  with, in one query; `SubscriptionRepository`, with `forSubscribers()`, `pendingWithoutOrder()`,
  `pendingCreatedBefore()` and `periodOverBy()`, which reads no pending subscription, each with a `limit`;
  `GiftRepository`, with `findByCodeHash()`; `SeatRepository`, with `holdsSeat()`, which counts the seats assigned
  before the member's; their Doctrine adapters.
- `PhilCommerceSubscriptionBundle`, extension alias `phil_commerce_subscription`, which refuses to load without
  `PhilCommerceBundle`; the keys `payment_attempts`, `abandon_pending_after_days` (7 by default),
  `immediate_downgrades` (`false` by default) and `gift_redeem_within_days` (365 by default).
- The Flex recipe in `recipe/0.1`: the bundle registered, its defaults needing no configuration file.
- The documentation in `doc/`, one file per topic, indexed by the README; its French mirror in `README.fr.md` and
  `doc/fr/`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
