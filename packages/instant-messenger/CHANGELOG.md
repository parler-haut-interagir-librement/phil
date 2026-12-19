# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/instant-messenger` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.4-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.
- Accepts `phil/enums` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

## 0.1.2-alpha - 2026-12-08

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- `InvalidHandle` no longer copies the input into its message, which may reach a log: a handle mistyped is most often
  the real one, a user name or a phone number. The message names the service, `The text is not a WhatsApp handle.`,
  and the new property `$input` keeps the first 100 characters of the input, for a form that shows it back to the
  person who typed it.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/phone` 0.1.2-alpha, which no longer writes the number typed in the messages of its exceptions; earlier
  versions are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-11

### Added

- `MessengerType`, `KnownMessenger`, `Handle`, `Messengers`; `InstantMessengerException` and `InvalidHandle`.
  `Messengers::detect()` reads the input once, and a service parses a link only when it publishes one and the input
  has a dot. `Handle::fromCanonical()` takes back a handle kept in its canonical form without reading it again, so a
  phone number a later import of the numbering plans does not know still loads.
- Phone numbers read by `phil/phone`: in their international form, in their country's plan, without an extension;
  shown in the international format.
- Telegram's own pages, `t.me/joinchat/…`, `t.me/addstickers/…`, `t.me/proxy` and the like, are not user names.
- LINE official accounts: `@id`, and the links `line.me/R/ti/p/@id`, kept with their `@` and linked as
  `https://line.me/R/ti/p/@id`; the links `line.me/R/ti/p/~id` are read. A LINE friend code, `line.me/ti/p/AbCd…`,
  is not a LINE ID.
- XMPP: an address with `?`, `#` or a control character in its user is refused, and `link()` percent-encodes the
  user as RFC 5122 writes it, so an `xmpp:` link opens a conversation with the address shown, never another.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
