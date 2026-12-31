# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/digital-downloads-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Changed

- The development requirements accept `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as
  0.8.

## 0.2.1-alpha - 2026-12-29

### Security

- Refuses `phil/commerce-bundle` before 0.8: on MySQL and MariaDB, those versions took two orders whose numbers differ by
  case for one. Run its migration on MySQL and MariaDB.

## 0.2.0-alpha - 2026-12-26

### Security

- `pages.public_origin`: the secret links of the emails are generated on the canonical address of the site, whatever
  `Host` the request carried. A forged `Host` could send the secret of a download page to another site.
- The form that sends the page again no longer tells, by the time of its answer, whether an address holds purchases: the
  rights are read and the email sent after the response.
- An email refused is logged without its message, which often repeats the buyer's address.
- `pages.stamp_ttl`, a day by default: the stamped PDF, which name their buyer, leave the cache. They stayed there for
  good.

### Changed

- **Break.** With `pages`, the bundle refuses to boot in the `prod` environment when neither `pages.public_origin` nor
  `framework.trusted_hosts` is set.
- Requires `phil/digital-downloads` 0.3, and `phil/url`.
- The stamped PDF are cached under another key. Those of 0.1 never expire: clear the pool of `pages.stamp_cache` once.
- The refusal of a name in the form of a free product announces 160 characters, the most the mark holds beside the
  order; the answer of the two forms invites to ask again when nothing arrives.
- The development requirements accept `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The Flex recipe of this version is `recipe/0.2`, with `public_origin` commented among the pages; `recipe/0.1` stays as
  released.

### Fixed

- A new download page opens once its email is accepted: an email refused left the buyer without any working link.
- An email refused by the mail server no longer answers 500 to the forms, and a confirmation link refused no longer
  makes the address wait a minute.
- A payment no longer fails on a buyer's name that cannot be stamped, nor on an address no email can be written to; both
  forms refuse such an address with their error.

## 0.1.1-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Added

- `PhilDigitalDownloadsBundle` and its configuration `phil_digital_downloads`: `Downloads` of `phil/digital-downloads`
  on the application's `catalog`, links signed by `uri_signer` for `link_lifetime`, the rights and the pages in Doctrine
  DBAL or in memory, and `DownloadsSchemaListener` for the migrations.
- `CommercePurchases`, the bridge with `phil/commerce-bundle` under `commerce`: the products of the download lines of a
  paid order granted to the address `Application\Port\Recipients` gives (`Recipient`), revoked once the order is
  refunded in full or cancelled; a partial refund revokes nothing; a line that cannot be granted is logged, never
  thrown while the payment is applied. `phil/commerce-bundle` is suggested, not required. With `pages`, the buyer gets
  the address of their download page by email; an email the transport refuses is logged. `Recipient` carries the
  locale of that email.
- `Giveaways` of `phil/digital-downloads`, with `confirmation_lifetime`, its requests in Doctrine DBAL or in memory, and
  the command `phil:digital-downloads:purge` that removes the requests never confirmed.
- `MigrateKeysCommand`, `phil:digital-downloads:migrate-keys`, with `commerce` and the Doctrine store: the rights that
  `phil/digital-downloads` 0.1 kept under the address wholly in lowercase moved to the address `Recipients` gives for
  their order; a key two mailboxes share refused and listed, and the command then ends in failure; nothing moved
  without `--force`.
- Under `pages`, the routes of `config/routes.php`: the download page at its secret address, with each format signed
  for the download route; the form that sends the page again, the same answer whether the address bought or not; the
  download, served from `directory` by `BinaryFileResponse` or read by the `reader` service, a stamped PDF kept in
  `stamp_cache`; the form of a free product, which emails a confirmation link, and the page of that link, which grants
  the files with a button, never on its GET, then opens and emails the download page.
- The pages private, never cached or indexed, without a referrer; the forms checked by the stateless CSRF token
  `phil_digital_downloads`; the templates and the layout overridable; the emails in plain text through Mailer's
  transports, in English and in French.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_digital_downloads.yaml`, with the
  catalog to write and the pages commented.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- The development requirements take `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

### Security

- Requires `phil/digital-downloads` 0.2.0-alpha or later, its latest security release.
