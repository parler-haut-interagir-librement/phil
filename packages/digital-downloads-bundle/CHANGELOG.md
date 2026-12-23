# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/digital-downloads-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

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
