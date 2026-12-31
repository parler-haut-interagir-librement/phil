# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-stored-value-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.1-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

### Fixed

- A note on a movement longer than 255 characters is refused before any value moves, by `GiftCards::load()`, `void()`
  and `voidFor()`, `GiftCardBatches::void()` and `StoreCredits::grant()`: its end was dropped without a sign.

## 0.4.0-alpha - 2026-12-29

### Added

- With `phil/privacy-bundle` 0.6.4 or later, a customer's store credit is part of their access and erasure requests. The
  export gives the balances and their movements. The erasure replaces the customer by a random pseudonym and clears the
  notes; the balance stays in the accounts, and nobody can spend it any more. See
  [Personal data](doc/stored-value.md#personal-data).
- The port `StoreCreditRecords`, which reads and erases the store credits of a customer.

### Security

- **Migration.** On MySQL and MariaDB, `ann` no longer sees nor spends the store credit of `Ann`, and has a credit of
  her own: `BinaryKeysListener` gives `holder` the `utf8mb4_bin` collation, and the repository tells apart two holders
  that differ by a trailing space. See [Upgrading to 0.4](doc/installation.md#upgrading-to-04).
- **Migration.** On MySQL and MariaDB, the order `a-1` gets the gift cards it sold when `A-1` already got its own, and
  a load or a grant is no longer taken for the replay of another whose key differs by case: `order_number` and
  `idempotency_key` take the same collation, in the same migration.
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- The documentation warns that voiding the cards of a cancelled order also takes away what was loaded on them since.

### Fixed

- An order paid in full with a gift card or store credit is announced by `OrderPurchased`, once: it never was, so that
  its courses, downloads and seats were not granted, nor its wish list counted. An order already paid that way is not
  announced afterwards: grant by hand what it bought. See
  [Paying with stored value](doc/stored-value.md#paying-with-stored-value).
- The value held at a moment no longer depends on the time zone it is asked in: `occurred_at`, `opened_at` and
  `issued_at` are written, compared and read in UTC. The schema does not change. **When PHP or your clock was not in
  UTC**, convert the rows once: see [Moments in UTC](doc/installation.md#moments-in-utc). The expiry of a card does not
  change.

## 0.3.1-alpha - 2026-12-26

### Changed

- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.

### Security

- `GiftCards::issueFor()` issues the cards of an order only once its money came in. It read what a new payment may still
  ask, so a payment started and never finished, only authorized, declared offline and not received, or disputed let the
  cards out, ready to spend. The completed payments, less their refunds, must now cover the order; otherwise
  `StoredValueRefused` names the amount still to collect. An application that calls it from the page the buyer returns
  to now gets that exception: call it once the notification of the processor is applied. For an order whose cards are
  already issued, a dispute makes the call throw as well, instead of giving the cards back; they stay active until
  `voidFor()`.

## 0.3.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

### Security

- Refuses `symfony/mailer` and `symfony/mime` before 8.2.2 when installed: the package runs them when the application
  has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no
  longer accepted. The advisories fixed: `symfony/mailer` `CVE-2026-149610` and `CVE-2026-151733`; `symfony/mime`
  `CVE-2026-149604` (high), `CVE-2026-149605` (high), `CVE-2026-149606` (high), `CVE-2026-149607` and `CVE-2026-149608`.

## 0.2.6-alpha - 2026-12-16

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/paged-media` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.5-alpha - 2026-12-15

### Added

- Gift cards issued and voided in batches, under a label: `GiftCardBatches::issue()` issues 1 to 1,000 cards of the
  same value, paid or given, each with its code, and stores the batch with its cards at once, all or none; `batch()`
  finds it; `cards()` lists its cards; `void()` voids those still active. A label is 1 to 64 characters and names one
  batch, unique in the new table `phil_commerce_stored_value_batch` beside the batch's moment and number of cards
  (`GiftCardBatch`): a second batch under it is refused, whether in the same unit of work or from another request at
  the same moment. Each card keeps the batch's identifier, `Instrument::$batch`, in the nullable column `batch` of
  `phil_commerce_stored_value_instrument`, indexed: a migration creates the table and adds the column without touching
  the existing rows. Batches are stored and read through the port `GiftCardBatchRepository`, which
  `DoctrineStoredValueRepository` implements.

### Changed

- Accepts `phil/ddd-bundle` 0.4, the minor version its main branch opens, as well as 0.3.
- Accepts `phil/money` 0.2, the minor version its main branch opens, as well as 0.1.

### Security

- Requires `phil/commerce-bundle` 0.5.7-alpha, released beside this version, which requires the security release of
  `phil/safe-http`; earlier versions are no longer accepted.

## 0.2.4-alpha - 2026-12-11

### Added

- The code of each newly issued gift card sent by email, `GiftCardCodes::send()`, to the buyer or to the person the card
  is for, with the buyer's name and message (`GiftCardRecipient`), through the port `GiftCardCodeSender`. Its adapter
  `MailerGiftCardCodeSender` sends it through Symfony Mailer, in English or in French, as a plain-text part and an HTML
  part without image, link or tracking; it is registered when `code_mail` is enabled, with the address the codes are
  sent from and the name of the shop. `symfony/mailer` is suggested.
- The code waits sealed while its email is queued: `MailerGiftCardCodeSender` seals it for its recipient with
  `GiftCardCodeSeal` — XChaCha20-Poly1305, `pcsv.v1.xchacha20poly1305.`, under a key derived from `code_mail.secret`,
  `%kernel.secret%` by default —, and `GiftCardCodeUnsealer`, a listener of the Mailer's `MessageEvent`, opens it only
  in the transport that sends the email. A Messenger message, its retries and its failure transport hold no code in
  clear.
- The value held on gift cards and store credit at a moment, per currency (LS-10): `StoredValueLiability::at()` sums,
  from the movements up to that moment, the balances of each kind, origin and currency, with the value on cards past
  their expiry apart, in `LiabilityLine`. It reads them through the port `StoredValueLedger`, which
  `DoctrineStoredValueRepository` implements.

## 0.2.3-alpha - 2026-12-08

### Security

- Requires `phil/commerce-bundle` 0.5.5-alpha, whose payment webhook refuses a body declared too long before reading it,
  and whose messages no longer copy a client address; earlier versions are no longer accepted.

### Added

- The tests give their instants in UTC, as the mock clocks do: run outside UTC, a card that had expired was still
  usable, and a refund to it seemed to go nowhere.

## 0.2.2-alpha - 2026-12-01

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.

### Security

- Requires `phil/commerce-bundle` 0.5.4-alpha, which bounds the body of a payment webhook it reads before the gateway
  verifies it, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.
- Requires `phil/paged-media` 0.1.2-alpha, which puts a timeout on its calls to the vault, and no longer accepts the
  vulnerable versions of its own dependencies; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.2.0-alpha - 2026-11-24

The movements table gains two columns and two unique constraints, and
`GiftCards::issueFor()` returns a `GiftCardIssuance`. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Added

- The optional `idempotencyKey` argument of `GiftCards::load()` and `StoreCredits::grant()`, last of each: asked again
  with the same key on the same instrument, the operation adds nothing and returns the card, or the movement first
  recorded; a key replayed with another amount is refused with `InvalidValue`. `Movement::$idempotencyKey`, column
  `idempotency_key`, unique with `instrument`; `Instrument::credit()` takes the key, and
  `Instrument::checkIdempotencyKey()` refuses one that is empty, padded or longer than 128 characters.
- `Movement::$issuedUnit`, column `issued_unit`: the rank of a card among the cards its order issued, unique with
  `order_number` and `kind`; the `issuedUnit` argument of `Instrument::giftCard()`.
- `GiftCardIssuance`, which `issueFor()` returns: iterable over the cards issued now, with their codes, and every card
  of the order in `cards`.
- `InstrumentRepository::addIssuedCards()`, which stores an order's cards at once, all or none, and returns `false`
  when another request stored them first, and `InstrumentRepository::movementUnderKey()`.
- Integration tests on SQLite, MySQL and PostgreSQL that issue the cards of one order from six processes at once.
- The documentation of value created once, of replaying a Messenger message, and of the migration from 0.1.

### Changed

- It requires `phil/commerce-bundle` 0.5, the minor released the same evening.
- `GiftCards::issueFor()` stores the cards it issues at once, through `addIssuedCards()`, and returns a
  `GiftCardIssuance` instead of a list: a `foreach` over it goes through the same cards as before.
- `DoctrineStoredValueRepository` stores an order's cards with an entity manager of their own on the same connection,
  so that a refusal leaves the application's entity manager open, and the application's listeners see them stored;
  `doctrine/dbal` and `doctrine/event-manager` are requirements.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6), and of each development
  requirement (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

### Fixed

- It requires `phil/commerce-bundle` 0.4, the version published on 2026-11-20, beside which its requirement of 0.2 or
  0.3 kept it from installing.

### Security

- Two requests issuing the gift cards of the same order at the same moment each counted the cards already issued before
  the other stored its own, and together issued them twice: each card is now issued under its rank among the order's
  cards, which a unique constraint keeps once, and the request that comes second issues none and returns the cards of
  the first.
- A load or a grant replayed — a Messenger message retried or delivered twice — added its value again: under an
  idempotency key, it is now recorded once per instrument, by a unique constraint.

## 0.1.0-alpha - 2026-11-20

### Added

- `Instrument`, `Movement`, `InstrumentKind`, `MovementKind`, `GiftCardCode`, `StoredValueRefused`.
  `Instrument::assertRedeemable()` and `canTakeValue()`: an instrument checks that it is active and unexpired before
  it checks the amount.
- `GiftCards`, which takes the core's `Payments`: `issueFor()` refuses an order with anything left to pay
  (`StoredValueRefused::notPaid()`), and `voidFor()` voids the cards of a cancelled order. `IssuedGiftCard`,
  `StoreCredits`.
- `GiftCardOrigin` (`Given`, `Paid`), `Instrument::$origin` and `Instrument::$specificService`, columns `origin` and
  `specific_service`: a given card may expire, a paid card only when it is for a specific service, and
  `Instrument::giftCard()` refuses any other expiry; `GiftCards::give()`, and the `origin` and `specificService`
  arguments of `GiftCards::issue()`; the cards `issueFor()` issues are paid, without expiry. The documentation says
  that each shop checks the law that applies.
- `Infrastructure\Pdf\GiftCardPdf`: a card just issued printed on one page the size of a payment card, with the native
  PDF writer of `phil/paged-media`, which the bundle requires; labels and fonts given by the application.
- `StoredValuePayments`, which refuses a voided, expired or empty instrument before the core's payment is created.
- `GiftCardSellables`, the core's `SellableResolver` for the type `gift_card`; `StoredValueGateway`, the core's
  `PaymentGateway` for the methods `gift_card` and `store_credit`. A refund to a gift card voided or expired since it
  paid becomes the store credit of the order's customer, or is refused with a clear message; the port
  `Application\Port\StoreCreditHolders` names that customer for a refund a gift card cannot take.
- `InstrumentRepository`, with `cardsIssuedFor()`, and `DoctrineStoredValueRepository`.
- `PhilCommerceStoredValueBundle`, extension alias `phil_commerce_stored_value` (`gift_card.label`,
  `gift_card.tax_category`, `gift_card.max_value`), which refuses to load without `PhilCommerceBundle`.
- The Flex recipe in `recipe/0.1`: the bundle registered, its defaults needing no configuration file.
- The documentation in `doc/`, one file per topic, indexed by the README; the installation guide lists
  `ext-mbstring` among the requirements.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
- Refunds under an idempotency key, the one of the core's `PaymentGateway::refund()`: `StoredValueGateway` records
  the refund on the payment under its key before it gives the value back, so that a refund asked again gives nothing
  more.
