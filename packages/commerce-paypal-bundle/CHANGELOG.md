# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-paypal-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.3-alpha.

### Changed

- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

## 0.1.2-alpha - 2026-12-29

### Security

- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.

## 0.1.1-alpha - 2026-12-26

### Changed

- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

## 0.1.0-alpha - 2026-12-18

It needs phil/commerce-bundle 0.5.7, for `DeclaresCapabilities`.

### Added

- `PayPalPaymentGateway`, the `PaymentGateway` of phil/commerce-bundle for PayPal (EC-01): `start()` creates an order
  of the Orders API v2 for the payment's amount, under the request id `phil-payment-<payment id>`, and answers PayPal's
  page of approval; `complete()` captures or authorizes the approved order from the return page.
- Capturing later with `manual_capture`: the order is only authorized, and `capture()` takes part or all of it as its
  final capture, under the request id `phil-capture-<payment id>`; PayPal releases the rest.
- Refunds, whole or partial, of the order's capture under the key phil/commerce-bundle gives; the refund names its
  order in its `custom_id`.
- Declared capabilities: refunds, whole or partial, always; a capture later, whole or partial, with `manual_capture`.
- Webhooks verified by PayPal (`/v1/notifications/verify-webhook-signature`), the event sent byte for byte; the five
  transmission headers and the certificate's PayPal address checked first. The events of the order, its authorization,
  its capture and its refunds read; an approved order completed by its webhook; any other event ignored.
- `PayPalApi`: PayPal's REST API over phil/safe-http, an OAuth 2.0 token kept until a minute before it expires and
  asked again once on a `401`, the sandbox or the live host, errors named by PayPal's name, issue and debug id.
- The configuration `phil_commerce_paypal`, its Flex recipe, a fuzz target of the events, and a test against PayPal's
  sandbox, skipped without its credentials.

### Changed

- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.
