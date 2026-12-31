# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-storefront-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.1-alpha.

### Added

- The review of a cart that holds more units of a sellable than an order may says so, and links to the cart.
- A product or a variant sold from a minimum quantity says it on its page, with the price of that quantity; the form
  starts at it, and the schema gives it as `eligibleQuantity`.
- A quantity a rule refuses, when a product is added or the cart changed, is explained in the rule's words, with the
  minimum; the cart's component keeps the quantities typed.

### Changed

- Requires `phil/commerce-bundle` 0.8.1, which finds that issue and gives the smallest quantity of a sellable.
- Refuses `phil/commerce-wholesale-bundle` before 0.3.1, whose quantity rules made a product page fail.
- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.

### Fixed

- The page of a product whose quantity rule refuses one unit, or of its family, answered with an error 500: the price
  asked for is that of the smallest quantity allowed.
- The customer who claims a guest's order is counted in characters, as the column counts it: 200 accented letters were
  refused.
- The error of the details page says how long a field of the address may be.

## 0.4.0-alpha - 2026-12-29

The [upgrade notes](UPGRADE.md) give the steps.

### Security

- The page of a product whose sale is reserved opens to its audience only: it opened for everyone, with its price and its
  schema.org data. The others get the answer of a product that does not exist, on the page and from `POST /cart/add`,
  which took the product and showed its name and price in the cart. A family's page no longer shows its reserved
  variants, nor their values among `ProductView::$choices`. The page of a reserved product is sent with
  `Cache-Control: private, no-store`. A sale reserved to a group needs the new port `CustomerGroups`: see the upgrade
  notes.
- **Migration.** On MySQL and MariaDB, the checkout and the cart of the order `A-1` are no longer found for `a-1`, and
  the order `a-1` has its own checkout: `BinaryKeysListener` gives `order_number` the `utf8mb4_bin` collation in both
  tables.
- **Migration.** On MySQL and MariaDB, the orders on the account page of `ann` are no longer mixed with those of
  `Ann`, nor with those a customer named `ánn` claimed: `claimed_by` takes the `utf8mb4_bin` collation in the same
  migration, as the customers of `phil/commerce-bundle` 0.8 do, and `DoctrineCustomerOrders` compares the lengths too,
  which tell apart two identifiers that differ by a trailing space.
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. The orders of a customer are joined to their checkouts by the order
  number: run both migrations together.
- Refuses `phil/commerce-logistics-bundle` before 0.7: on MySQL and MariaDB, the reservations and shipments of the
  order `A-1` were taken for those of `a-1`. Run its migration on MySQL and MariaDB.
- Requires `phil/commerce-catalog-bundle` 0.4, and no longer accepts the versions before it, which sold the variants of
  a reserved sub-family to everyone and where, on MySQL and MariaDB, the community copy of `Ann` was taken for one of
  `ann`. Run its migration on MySQL and MariaDB.

### Added

- The port `Application\Contract\CustomerGroups` gives the groups of who looks at the shop, for the sales reserved to a
  group; `NoCustomerGroups`, the default, gives none. `StorefrontContext::shopper()` gives the shopper.
- The contract `OrderStock`, which `LogisticsOrderStock` implements for `phil/commerce-logistics-bundle`; a service of
  this name in the application replaces it.

### Changed

- **Break.** `ProductDetails` takes `ProductAccess` in place of `ProductAvailability`, and `Carts` takes the
  `ProductRepository` and `ProductAccess` after `OrderNumbers`. `ProductDetails::of()` and `Carts::add()` take the
  shopper last, a guest when it is left out. An application that builds neither changes nothing.
- Requires `doctrine/dbal` 4.6 by its name, which came with the ORM until now.
- The orders of an account are found by queries that each use an index, with the one `phil/commerce-bundle` 0.8 adds,
  instead of one that read the whole table.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- **Break.** `UnitOfWork` gains `transactional()`: an application with its own implementation adds it.

### Fixed

- The schema.org data of a product that cannot be ordered says `OutOfStock`, as the merchant feed does: it said
  `InStock`.
- A signed-in customer whom an audience names can place their order: the review ran before the order had its customer,
  and always refused the reserved line.
- A store that also has `phil/commerce-logistics-bundle` no longer sells more than its shelves hold: an order placed
  reserves its units in the transaction that stores it, without a setting. Buyers who place an order for the same
  product at the same moment wait for each other, and the one left without stock goes back to the review page, where the
  line says so. Backorders and products without tracked stock are sold as before, and so is everything in a store
  without the logistics module.

## 0.3.0-alpha - 2026-12-26

The [upgrade notes](UPGRADE.md) give the steps.

### Changed

- **Break.** `CheckoutFlow::place()` takes the fingerprint of what the buyer reviewed before the customer, and the review
  page posts it in `reviewed`: an application that overrides `checkout/review.html.twig` adds the field, without which
  no order is placed. `CheckoutFlow::fingerprint()` gives it, and `needsDelivery()` tells whether a delivery is left to
  choose.
- **Break.** `ClaimLinks::issue()` returns a `ClaimLink`, the address and the identifier of the claim, and `reissue()`
  gives another link of the same claim. `AccessLinksClaimLinks` takes a clock.
- **Break.** The Live Component `PhilStorefrontCart` names a line by its reference: `remove` takes `line` instead of
  `index`, and `quantities` is keyed by `lineKey()`. An application that overrides `components/Cart.html.twig` follows.
- **Migration.** `phil_storefront_checkout` has two more columns, `claim_link` and `claim_sent_at`.

- The development requirements accept `phil/access-links` 0.3, as well as 0.2.
- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- Requires `phil/commerce-catalog-bundle` 0.3.2-alpha, its latest security release, at least; earlier versions, which
  accept a `phil/redirects-bundle` whose CSV export could run a cell as a formula, are no longer accepted.

### Fixed

- A delivery method chosen and no longer offered, because the cart, the address or the store changed, sends the buyer
  back to the delivery step, which says so, even when no other method is left. The order was placed without its delivery
  charge.
- An order that changed since the review was shown — a line, a price, the address, the delivery, a promotion that
  ended — is not placed: the review is shown again, with what the order is now. A review left open in a tab placed
  items and a total the buyer had not seen.
- The claim link of an order leaves with the retry of its message when the mail server refused it. The retry sent
  nothing and counted as a success. The email may leave twice when a failure follows it: both links open, for one claim.
- "Remove" and the quantities of the cart's Live Component go to the line they were shown for. When another tab changed
  the cart, they went to the line that had taken its position; now nothing changes, and the page says that the cart did.

- A claim link is used once the order has its customer. It was used first: a failure of the commit then left the order
  without its customer, and no other link was ever sent. The same customer may confirm again until the link expires, and
  a link lost to that failure opens again. An adapter of `ClaimLinks` returns the order from `orderOf()` until the link
  expires, even once used.
- The same submission of the checkout starts the payment that the first one stopped before, from 90 seconds after the
  placement on. The buyer was sent to the confirmation, and had to ask to pay again.

## 0.2.0-alpha - 2026-12-22

### Changed

- **Break.** The orders of an account are read in one query, for display only: the page read each order apart. The
  port `CustomerOrders` gives them by `ordersOf()`, which replaces `numbersOf()`; an application with its own adapter
  returns the orders instead of their numbers.
- A test holds the list of the products and the orders of an account to their number of queries, so that no query is
  added for each row. The development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Fixed

- The body of the email that carries the claim link is translated: it showed the translation keys
  `storefront.claim.email.body` and `storefront.claim.email.ignore` in place of the text, in every locale.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Added

- The list of a channel's products, page by page with the catalogue's cursor, filtered by category, availability and
  price in a link to share, read in bounded chunks.
- The product page: the variants of a family, the price of the core's unit price resolvers, the availability, the
  add-to-cart form, and the schema.org `Product` in JSON-LD, without an offer when the price is hidden.
- The cart: an order in the cart state, found by a random token in an `HttpOnly`, `Secure`, `SameSite=Lax` cookie and
  stored as its SHA-256; bounded quantities; the Live Component `PhilStorefrontCart` over a plain form, on
  `symfony/ux-live-component` 3.8.1 or later and Twig 3.31.1 or later: served by its name only, never by its class,
  nothing rendered for an action refused before it runs, and the cart never written into the address bar.
- Checkout: the buyer's details copied into `phil_storefront_checkout`, the tax zone of the address, the delivery
  methods of `DeliveryOptionSource`, the placement once per idempotency key, the payment through the core's
  `Payments`, and a confirmation without tracking.
- The core's API used where the storefront kept its own: the methods offered are the `payment_methods` the core's
  `PaymentMethods` accepts now, the method chosen is kept on the order, and the review lists the issues the core's
  `OrderModifier` keeps on the cart — a price changed, accepted by `POST /checkout/acknowledge`; a line no longer sold;
  a method withdrawn — which block the placement until resolved.
- Pay again: a payment that fails to start leaves the order placed; the confirmation of an order that still owes
  offers `POST /checkout/pay-again`, which creates a payment link of the core's `PaymentLinks` and revokes those still
  open; `/pay?token=…` shows the order as placed, never the buyer's email or address, and pays what is left;
  `Application\PaymentRetries` for an application that sends the link itself.
- Guest checkout: no customer record unless the buyer asks for one, and the claim of the order afterwards by a
  one-time link of `phil/access-links` sent to the order's address, through Mailer's transports so that no queue
  keeps the address or the link; with `claims.bus`, a worker sends it from a `SendClaimLink` message that holds the
  order's number and the locale only.
- The account: the orders of the signed-in customer through `CustomerAccounts`, the voter
  `phil_commerce_storefront.view_order`, and `POST /account/orders/{number}/pay-again`, which pays again from its page
  an order that still owes.
- The ports `CustomerAccounts`, `CustomerOrders`, `DeliveryOptionSource`, `TaxZones`, `OrderNumbers`, `ClaimLinks`,
  `ClaimLinkSender`, `ClaimLinkRequests` and `UnitOfWork`, with their defaults and adapters,
  `phil/commerce-logistics-bundle`'s among them.
- The command `phil:storefront:sweep`: idle carts let go, the details of guests forgotten after their retention.
- Stateless CSRF on every form, private pages never cached, replaceable Twig templates in English and French — the
  payment page that a processor's script finishes among them —, a stylesheet for AssetMapper, and the Flex recipe.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.
- The development requirements take `phil/commerce-logistics-bundle` 0.6, the minor version released with it, and no
  earlier one.
- The development requirements accept `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.
- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
