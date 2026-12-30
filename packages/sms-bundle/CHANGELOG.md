# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/sms-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Added

- `SmsSender::preview()` and `send()` take the parameters of the text: the segments, and the checks before sending, are
  those of the text once its values are in it. Counted with its placeholders, a text could be announced at two segments
  and leave in one, or the reverse. See [Parameters](doc/sending-and-receiving.md#parameters).

## 0.3.0-alpha - 2026-12-29

**When upgrading**: run the migration that the next `doctrine:migrations:diff` writes **before** the new code answers. It
adds two columns to `phil_sms_consent` and keeps every row. See
[Upgrading from 0.2](doc/configuration.md#upgrading-from-02).

### Security

- A START and a STOP read by two processes at once no longer leave the number opted in: the STOP prevails, in whatever
  order the two were recorded, unless the START was sent after it. There is nothing to migrate. See
  [A START and a STOP at once](doc/sending-and-receiving.md#a-start-and-a-stop-at-once).
- **Migration.** A START the provider delivers again, or late, after a STOP no longer gives the consent back: the person
  received texts again without having asked. A text already read is known by its identifier, and a START sent before the
  last withdrawal changes nothing; neither is answered with "welcome back". Give `InboundSms` its `id`, and the time the
  text was sent. See [Receiving](doc/sending-and-receiving.md#receiving).
- FIN, ANNULER, QUITTER, ARRET TOUT and STOP ALL withdraw the consent, as the Canadian short code policies recommend: the
  text was read as a message, and the person went on receiving texts. If your texts ask people to answer ANNULER for
  something else, change the word.
- `SmsPrivacy`: with `phil/privacy-bundle` 0.6.4 or later, the consents of a person's numbers are part of their access
  requests. An erasure withdraws a consent that still holds and keeps the history as proof. Unless your member
  identifiers are phone numbers, implement `SubjectPhones`. See
  [Access and erasure requests](doc/extension-points.md#access-and-erasure-requests).

### Added

- `Consents::text()` records what a person texted, and `InboundSms::digest()` tells one text from another. A
  `ConsentRecord` keeps the digest of its message and when it was sent.
- The container parameter `phil_sms.default_region`, for the packages that text through `symfony/notifier`.

### Changed

- **Break**: `ConsentStoreInterface` gains `holds()`: a store of your own implements it, and keeps `messageDigest` and
  `messageAt`.
- `ConsentSource` gains `Erasure`: a `match` of yours over its cases takes one more.

### Fixed

- A second STOP, or the same one delivered again, dispatches `RecipientOptedOut` again, with `repeated` set: a listener
  that failed the first time was never called again. A listener that sends a message or counts reads `repeated` first.

## 0.2.0-alpha - 2026-12-26

### Added

- REVOKE, OPT OUT, OPT-OUT and OPTOUT withdraw the consent, as the FCC asks in the United States. See
  [Receiving](doc/sending-and-receiving.md#receiving).

### Fixed

- "Arrêt !" and "DÉSABONNER" withdraw the consent when the phone sends the accent as a mark after its letter, in
  decomposed Unicode: the text was read as a message, and the person went on receiving texts.

## 0.1.0-alpha - 2026-12-18

### Added

- `DbalConsentStore`: the consent records in the table `phil_sms_consent`, through DBAL, one insert each and never an
  update; `ConsentTable` for a migration and `ConsentSchemaListener` for the schema the ORM generates. A row that no
  longer reads throws `UnreadableConsentRecord` instead of being skipped.
- The configuration `consent_connection`, the Doctrine connection of the table; not with `consent_store`.
- `SmsSender`: `send()` through the texter of `symfony/notifier`, to the number in E.164, after its checks — a text of
  UTF-8 that says something and takes no more than `max_segments` segments, a number of a numbering plan, mobile unless
  `require_mobile` is `false`, a recipient who has not withdrawn their consent; `preview()` counts the segments.
- `Segments` and `SegmentCount`: GSM-7 in 160 and 153 septets, UCS-2 in 70 and 67 code units, the extension characters
  and surrogate pairs counted two and never split, the characters that moved a text to UCS-2 named, and the warning
  when one character alone did; `Encoding`.
- `SmsReceiver`: STOP, START and HELP read on reception, in English and French (`Keyword`), the consent withdrawn at once
  with the message as proof, given back, a reply per keyword; `InboundSms`.
- `Consents`: the consent of each number, every change recorded with its instant, source and evidence;
  `ConsentRecord`, `ConsentStatus`, `ConsentSource`, `Contract\ConsentStoreInterface` and `InMemoryConsentStore`.
- `SmsEventConsumer`: the SMS reports of the webhooks of `symfony/webhook` named in `remote_event_consumers` —
  `SmsEvent::UNSUBSCRIBED` withdraws the consent, a delivery, a failure or a click dispatches `DeliveryReported`.
- The events `SmsSent`, `SmsReceived`, `RecipientOptedOut`, `RecipientOptedIn` and `DeliveryReported`, and the exceptions
  `InvalidSms`, `NumberRefused` and `RecipientOptedOut` under `SmsExceptionInterface`.
- The configuration `from`, `require_mobile`, `max_segments`, `default_region`, `consent_store`, `replies` and
  `remote_event_consumers`.
- The fuzz target `sms-text`, on the segment counter and the keyword reader.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_sms.yaml`, its consent store and webhooks
  commented.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- In the `prod` environment, the bundle refuses to boot with the records in memory: name `consent_connection` or
  `consent_store`. The recipe comments `consent_connection: default`.
