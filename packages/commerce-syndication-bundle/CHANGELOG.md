# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-syndication-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.1-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

### Fixed

- A partner's name longer than 255 characters is refused: it reached the column, which the database refused with an
  error, or MySQL cut without a sign outside its strict mode.

## 0.4.0-alpha - 2026-12-29

### Security

- **Migration.** On MySQL and MariaDB, the ledger entry, the parcels and the returns of the order `A-1` are no longer
  found for `a-1` of the same partner, and two parcels or two returns whose numbers differ by case are both kept:
  `BinaryKeysListener` gives these numbers the `utf8mb4_bin` collation in the three tables. See [Upgrading to
  0.4](doc/installation.md#upgrading-to-04).
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.

### Fixed

- On MariaDB 11.6.2 and later, the second of two returns of the same order received at once is recorded or refused as on
  MySQL and PostgreSQL, instead of failing with the error 1020: the webhook applies the message again, five times at
  most, when the lock of the order was lost, before anything was recorded or handed to a handler.

### Changed

- `SyndicationWebhookController` receives the core's `RetriedTransaction` in place of the entity manager; the container
  gives it. **Replace** `wrapInTransaction()` around `PartnerReturns::request()` by `RetriedTransaction::run()`: on
  MariaDB, the lock now throws the core's `LockLost`.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.3.2-alpha - 2026-12-26

### Changed

- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.3.1-alpha - 2026-12-22

### Fixed

- The claim of a message and the delay before its next attempt last the time set around a change of time, when the clock
  runs in a timezone that has one: it was an hour off.

## 0.3.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.2.0-alpha - 2026-12-16

### Changed

- `PartnerReturnRepository::lockReturnsOf()` is added: a store of the application's own implements it. `request()`
  of `PartnerReturns` is called inside a transaction, which also records the return; on Doctrine, it throws
  `TransactionRequiredException` outside one.
- `SyndicationWebhookController` applies each message in a transaction of its own, through
  `EntityManagerInterface::wrapInTransaction()`, flushed and committed, or rolled back when it is refused.
- Requires `phil/ddd-bundle` 0.4, `phil/money` 0.2, `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions
  published on 2026-12-15, and no earlier ones.
- Accepts `phil/standard-webhooks` 0.2, the minor version published on 2026-12-16, as well as 0.1.

### Security

- The bound on the units a return may take was not atomic: two returns of the same order admitted at once each read
  the earlier returns before the other was recorded, and together took more than the order held, with a credit to
  match. `PartnerReturns` now locks the order's entry in the ledger (`SELECT … FOR UPDATE`) before reading its returns
  again by a locking read, which sees what other transactions committed even under the repeatable reads of MySQL; the
  second return waits for the first, then counts it.
- Requires `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`.
- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.6-alpha - 2026-12-11

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.5-alpha - 2026-12-08

### Changed

- Requires `phil/safe-http` 0.3.0-alpha and `phil/url` 0.1.6-alpha, released beside this version; earlier versions are
  no longer accepted.
- The tests give their instants in UTC, as the mock clocks do: run outside UTC, a signed message seemed hours old and
  was refused with a 400.

### Security

- `SyndicationWebhookController` reads a partner's notification with `RequestBody::read()` of phil/safe-http: a
  `Content-Length` that declares more than `MAX_BYTES` is answered `413` before a byte is read and before the signature
  is checked, where the body was read to one byte past the limit first; a body without a length, or longer than its
  length says, is still read to one byte past it and no further.
- Requires `phil/commerce-bundle` 0.5.5-alpha, whose payment webhook refuses a body declared too long before reading it,
  and whose messages no longer copy a client address; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-01

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.

### Security

- Requires `phil/commerce-bundle` 0.5.4-alpha, which bounds the body of a payment webhook it reads before the gateway
  verifies it, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.
- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.
- `HttpClientTransport` posted a partner's messages with the raw HTTP client, to any address its endpoint named, and a
  partner's endpoint was only checked to begin with `https://`: an endpoint on the loopback, a private network or a
  cloud metadata address was reached by the courier. The endpoint is now read by `phil/url` and kept in its canonical
  form, an https address of a public host name, never an IP address, `localhost`, a single name, nor a user name or
  password; the refusal names the partner, never the address. The transport sends through `phil/safe-http`, whose
  `SafeHttpClient` wraps the client in Symfony's `NoPrivateNetworkHttpClient`: a host that is or resolves to a
  loopback, private, link-local or reserved address is refused, no redirect is followed, and either is status `0`,
  retried as no answer. `HttpClientTransport` takes a `SafeHttpClient`, `HttpClientTransport::limits()` gives the limits
  of a delivery, and the bundle registers the client as `phil_commerce_syndication.http_client`, reset between the
  messages of a worker. It requires `phil/url`, `phil/safe-http` and `symfony/service-contracts`.

## 0.1.3-alpha - 2026-11-29

### Security

- `SyndicationWebhookController` read the whole body before the `Inbox` verified its signature, without a limit. It
  reads the stream to one byte past `SyndicationWebhookController::MAX_BYTES`, 1 MiB, and no further, answers `413`
  beyond it, and the signature is verified on the bytes received.

## 0.1.2-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.1.1-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `symfony/polyfill-php86`
  1.43), and of each development requirement (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2,
  `symfony/http-client-contracts` 3.8).

### Fixed

- It requires `phil/commerce-bundle` 0.4, the version published on 2026-11-20, beside which its requirement of 0.2 or
  0.3 kept it from installing.

### Changed

- It requires `phil/commerce-bundle` 0.5, the minor released the same evening.

## 0.1.0-alpha - 2026-11-20

### Added

- `Partner`, `PartnerRole`, `OutgoingMessage`, `ReceivedMessage`, `SyndicatedProduct`, `FeedItem`, `LedgerEntry`, whose
  entry of an order keeps its lines (`lines`, `unitCostOf()`, `quantityOf()`) and whose `credit()` records a return
  under its `return_number`, unique by partner, order and return;
  `SyndicationRefused` and `UnknownPartner`. `ReceivedMessage` is keyed by partner and id. `OutgoingMessage::refused()`,
  `givenUpAt()`, `claim()` and `claimedUntil()`, columns `given_up_at` and `claimed_until`.
- `PublishedPrice` and `PublishedPriceRepository`, table `phil_commerce_syndication_published_price`: the prices a
  supplier published to each reseller, once per change. `pricesInEffectSince()` takes a list of SKUs and returns the
  prices in effect keyed by SKU, so `Inbox` reads those of every line of a forwarded order in two queries, after
  checking every line; `latestPrices()` gives the last price of a SKU sent to many resellers, in one query.
- `FedSku`, table `phil_commerce_syndication_fed_sku`, one row per reseller and SKU fed, kept by the `onFlush`
  listener `FedSkuIndex`; `PartnerRepository::resellersFed()`, through which `Publisher` finds the resellers a
  product update concerns without reading every reseller's list.
- `Partners`, `Publisher`, `Forwarder`, `Inbox`, `Courier`, `Ledger`, `PartnerKey`, `ForwardedOrder`;
  `SyndicatedSellables`, the core's `SellableResolver` and `SellableAvailability` for the type `syndicated`.
  `Publisher` and `Inbox` take a `PublishedPriceRepository`, and `Inbox` the `cost_grace_days`. The `Courier` claims
  each message before sending it, gives a message up at once on a 4xx other than 404, 408, 425 and 429, and holds
  back a partner's other messages for the run once one fails.
- `order.forwarded`: a line must carry a cost published to that reseller within the grace window, and the ledger
  records the supplier's own figure; an order number of more than 64 characters, or amounts that overflow, are
  refused as unreadable (`400`).
- The ports `MessageTransport` and `ForwardedOrderHandler`, the latter tagged
  `phil_commerce_syndication.forwarded_order_handler` by autoconfiguration.
- Shipment tracking: `shipment.sent`, `ShipmentTracking` (`notify()` on the supplier, once per parcel), `PartnerShipment`
  and `PartnerShipmentRepository`, table `phil_commerce_syndication_shipment`; the port `PartnerShipmentHandler`, tagged
  `phil_commerce_syndication.shipment_handler`. Only an order in the ledger with the partner is tracked, within its
  SKUs and units.
- Returns: `return.requested` and `return.received`, `PartnerReturns` (`request()` on the reseller, `receive()` on the
  supplier), `PartnerReturn`, `ReturnState` and `PartnerReturnRepository`, table `phil_commerce_syndication_return`;
  the port `PartnerReturnHandler`, tagged `phil_commerce_syndication.return_handler`. No more is returned than the
  order holds less earlier returns, the credit is computed by each side from its own ledger and a differing one is
  refused; `LedgerRepository::entriesOf()`, and `findEntry()` reads the order's own entry.
- `MessageData`, which reads the data of a received message field by field; the fuzz target `partner-messages`.
- `PartnerRepository`, `MessageRepository` (with `wasReceived()`, which takes the partner, `claim()`,
  `purgeOutgoing()` and `purgeReceived()`), `SyndicatedProductRepository`, `LedgerRepository`, and
  `DoctrineSyndicationRepository`, its queries sorted by PHP's `\SortDirection` through `symfony/polyfill-php86`;
  every moment column a `datetime_utc_immutable`, written and read in UTC, the bundle requiring `doctrine/dbal`.
- `PhilCommerceSyndicationBundle`, extension alias `phil_commerce_syndication` (`identity`, `signing_key`,
  `tolerance`, `max_attempts`, `cost_grace_days`, `retention_days`), which refuses to load without
  `PhilCommerceBundle`.
- `SyndicationWebhookController`, `HttpClientTransport` and the `phil:commerce-syndication:deliver` command.
- Law 25: `ship_to` is cleared from an outgoing message once it is delivered or given up, and `MessageRetention`
  with the `phil:commerce-syndication:purge` command deletes messages after `retention_days`.
- The Flex recipe in `recipe/0.1`: the bundle registered, `config/packages/phil_commerce_syndication.yaml` on the
  environment variables `SYNDICATION_IDENTITY` and `SYNDICATION_SIGNING_KEY`, and the partners' route in
  `config/routes/phil_commerce_syndication.yaml`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
