# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/digital-downloads` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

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
