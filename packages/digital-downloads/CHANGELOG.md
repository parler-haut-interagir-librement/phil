# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/digital-downloads` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

### Added

- `Downloads::restoreOrder()`: the rights of an order given back when the refund that revoked them fails, or when the
  order is paid again.
- `Downloads::drawSecret()` and `openPage()`, the two halves of `issuePage()`: an application sends the address of the
  new page before it ends the previous one.
- `Downloads::stampedName()`: a name checked before `grant()`.
- `Giveaways::withdraw()`: a request forgotten when its link could not be sent.

### Changed

- **Break.** `Contract\EntitlementStore` has a new method, `restore(string $id): void`: a store of your own adds it. The
  tables do not change.
- **Break.** `grant()` throws `InvalidDownload`, no longer the `InvalidMark` of `phil/pdf-watermark`, for a name that
  cannot be stamped, and also refuses a name too long for the line once the order is beside it.

### Fixed

- A purchase whose name or address does not fit the 200 characters of the mark was never delivered, each download
  failing: its PDF carries the order alone.
- `revokeOrder()` returns the rights as revoked, with the date the store keeps; it returned them as they were before.

## 0.2.1-alpha - 2026-12-22

### Changed

- Requires `phil/pdf-watermark` 0.2, the minor version published on 2026-12-18, and no earlier one.

## 0.3.0-alpha - 2026-12-18

### Added

- `Doctrine\KeyMigration` and `Doctrine\KeyPlan`: the rights that 0.1 kept under the address wholly in lowercase
  moved to the address the shop received for their order, in one transaction; a key whose orders give two addresses is
  shared by two mailboxes, refused and listed; a right whose order gives no address of its key stays.

## 0.2.0-alpha - 2026-12-16

### Security

- `Email::normalize()` lowercases only the domain of an address and keeps the case of its local part, which may tell
  two mailboxes apart (RFC 5321, section 2.4): `Zoe@example.org` and `zoe@example.org` no longer share one download
  page, nor one order of `Giveaways::orderOf()`. Rights, pages and requests recorded before were keyed on the address
  wholly in lowercase: a buyer whose address has capitals in its local part no longer finds them on the page of that
  address. Before moving them to the address as the shop received it, or issuing a page again, check that no two
  mailboxes of the shop share the lowercase key.
- Requires `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`.

## 0.1.1-alpha - 2026-12-15

### Added

- `Giveaways`: a product marked `free` given against an address by double opt-in. `request()` keeps the SHA-256 of a
  secret of 256 bits for the confirmation link, and sends nothing for the same address and product within a minute;
  `claim()` shows what a live link gives; `confirm()` grants once, under the order `orderOf()` of the address, while the
  link works (a day by default, from 10 minutes to 7 days); `purge()` removes the requests never confirmed.
- `Claim`, `Contract\ClaimStore`, `Memory\InMemoryClaimStore` and `Doctrine\DbalClaimStore`, with the table
  `phil_download_claims` added by `DownloadTables::configure()`, and the abstract test `ClaimStoreContract`.
- `Product::$free`.

### Changed

- The stamp of a product's PDF depends on how it is handed out: `watermark` defaults to `null`, which stamps free
  products and leaves products for sale unstamped, as before; `true` or `false` still decides for the product.

## 0.1.0-alpha - 2026-12-11

### Added

- `Product`, `File` and `Format`: the files of a product, each in one or more formats, at a version; a file revised,
  withdrawn, or kept for later buyers; the identifiers, addresses, titles, keys, media types and file names checked.
- `Entitlement`: the files a sale grants, fixed at purchase; a file withdrawn later stays, a file added later goes to
  earlier buyers unless kept for later buyers.
- `Downloads::grant()` and `revokeOrder()`, both idempotent: one right by order and product, revoked once.
- The download page: `issuePage()` returns a secret of 256 bits, of which only the SHA-256 is kept, and ends the
  previous page; `shelf()` lists the purchases of the address, newest first, without the revoked ones.
- The links: `link()` signs the route's address with `UriSigner` for 15 minutes by default, from 1 minute to 1 day;
  `deliver()` checks the signature, the expiry and the purchase again, and throws `DownloadRefused` otherwise.
- The PDF of a product with `watermark: true` delivered with a mark, the buyer's name or address and the order number,
  stamped by `FileContents` through `phil/pdf-watermark`; `Delivery::cacheKey()` to cache it. A PDF that cannot be
  stamped, unreadable or encrypted, throws `UnreadablePdf` rather than being delivered unmarked; a format is a PDF by
  its media type, `application/pdf` or `application/x-pdf`, or by the `.pdf` extension of its file name.
- `owners()`, the addresses that hold a product, to tell them of a new version.
- `Contract\Catalog`, `Contract\EntitlementStore` and `Contract\FileReader`; `InMemoryCatalog`,
  `InMemoryEntitlementStore`, `DbalEntitlementStore` and `DownloadTables`, binary on MySQL and MariaDB.
- `Exception\DownloadsException`, `InvalidDownload` and `DownloadRefused`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
