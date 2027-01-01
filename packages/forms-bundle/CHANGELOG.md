# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/forms-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.0-alpha.

**To do when upgrading**: run `doctrine:migrations:diff`, then the migration it writes, with the deployment. It adds
`sent_key` to `phil_form_entry`, which every reading of an entry reads. See the [upgrade notes](UPGRADE.md).

### Added

- `previous_digest_keys` keeps the keys `digest_key` replaced, so that access and erasure requests by address still find
  the entries kept under them. `digest_key` is `kernel.secret` by default: changing that secret made those requests find
  nothing, and an erasure said it was done.
- `phil:forms:rekey-addresses` recomputes under `digest_key` the digests kept under the previous keys, from the address
  each entry holds: the old key can leave the configuration at once, after a leak for instance. See
  [Changing the key](doc/entries.md#changing-the-key-of-the-addresses).
- An access or erasure request whose subject is `guest:` and an address reaches only the entries of visitors, never those
  of an account whose identifier is that address. The default `GuestSubjects` of `phil/privacy-bundle` still gives the
  bare address: see [Entries](doc/entries.md#a-visitor-whose-address-is-an-accounts-identifier).

### Changed

- **Break.** `FormRepository::about()` takes any number of digests, `about(string $subject, string ...$emailDigests)`. A
  repository of your own follows; a call with one digest is unchanged.
- Requires `phil/spam-protection` 0.2, whose types the bundle now names itself.

### Fixed

- Pressing Send twice no longer shows a refusal for an answer that was received, which led people to send it again: the
  second request is answered as the first, one entry is kept, and one place taken. A page sent again before that, or with
  other values, says it was already sent.

## 0.5.0-alpha - 2026-12-26

**To do when upgrading**: run `doctrine:migrations:diff`, then the migration it writes, with the deployment. It creates
`phil_form_attachment` and `phil_form_abandonment`, which removing a form or an entry and `phil:forms:purge` read.

### Added

- Files attached to an entry leave with it: `EntryAttachments::attach()` lists the reference of a file the application
  keeps, and the application's `AttachmentStore` deletes it once the entry is purged, erased or removed with its form. A
  failure is tried again by `phil:forms:purge`, which fails while a file is left. A privacy export lists the references.
- `confirmation` on a text, email or URL field: typed a second time, compared, never kept.
- `requiredFrom` and `frozenFrom` on a field: required, or asked no more, from a day.
- Personal links with `phil/access-links` and `links.keys`: a person answers without signing in, and the entry is about
  them. The invitation, answered or not, is exported and erased with the entries of the person, leaves with the entry
  that answered it, and `phil:forms:purge` deletes the expired ones. Requires `phil/access-links` 0.3.
- `abandonment: true` counts, by field, the forms left without being sent: a total, without a date, a value or anything
  about the visitor.
- The `<title>` of a refused form starts with the number of errors.

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- The form's CSRF token is stateless, under its own identifier `phil_forms_entry`: it fell back to the session, whatever
  the application's configuration, so the page started a session. The documentation lists the traps of that protection, and
  why the page stays out of HTTP caches.

## 0.4.4-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.
- Requires `phil/spam-protection-bundle` 0.4.3-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.4.3-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

### Security

- Refuses `symfony/http-client`, `symfony/mailer`, `symfony/routing` and `symfony/security-core` before 8.2.2 when
  installed: the package runs them when the application has them, and the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-client`
  `CVE-2026-151740` (high), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`,
  `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` and `CVE-2026-149626`; `symfony/mailer` `CVE-2026-149610` and
  `CVE-2026-151733`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.4.2-alpha - 2026-12-16

### Changed

- Accepts `phil/standard-webhooks` 0.2, the minor version published on 2026-12-16, as well as 0.1.

### Security

- Requires `symfony/form`, `symfony/http-foundation` and `symfony/http-kernel` 8.2.2: the security releases of Symfony
  of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`; `symfony/http-foundation` `CVE-2026-149603` (high),
  `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`.
- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/spam-protection-bundle` 0.4.2-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.4.1-alpha - 2026-12-15

### Security

- An access or erasure request by address no longer reaches the entries a signed-in person sent: the digest of the
  designated email field now matches only the entries kept without an identifier, the ones already kept included.
  Before, proving a mailbox, as `phil/privacy-bundle`'s requests without an account do, exported the entries of every
  account that typed that address, their sealed values opened, or erased them (P-3 of the audit of 2026-12-13).
- Requires `phil/spam-protection-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer
  accepted.

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.4.0-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/stimulus-bundle`), for its hardening of the requests the components answer; earlier
  versions are no longer accepted.

### Changed

- Accepts `phil/spam-protection-bundle` 0.4.0-alpha, released the same day, as well as 0.3.2.
- A sealed value names its algorithm: `KeyManagementFieldSealer` seals in format 3, whose envelope starts with the
  format byte and a byte of algorithm, `1` for the KeyManagement component's envelope encryption, both authenticated
  with the value ahead of its context (DM-1, cryptographic agility). Values of format 2 still open; values of format 3
  do not open with an earlier release. `KeyManagementFieldSealer::FORMAT` is now 3; `LEGACY_FORMAT` and `ALGORITHM`
  are new.

## 0.3.1-alpha - 2026-12-08

### Security

- `Notification::to()` and `Form::notify()` name a recipient that is no email address by its position,
  `The recipient 2 of the notifications is not an email address.`, without copying the address into the message,
  which may reach a log.
- A webhook URL refused by `Form::notify()`, or that `WebhookNotifier` could not deliver to, is shown by
  `Phil\Url\ShownAddress`, by its origin alone, `/…` standing for its user information, path, query and fragment,
  where a receiver keeps its secret, and is cut to 100 characters; an empty user information is hidden too,
  `https://hooks.example.com/…`. A transport error is passed on with each URL in its message shown so, and no longer as the
  previous exception, since the HTTP client writes the whole URL in it.
- `Form::notify()` reads the webhook URL with `phil/url`, now required, where a regular expression cut it, and keeps
  its canonical form: `HTTPS://Bücher.Example:443/a/../hook` is kept as `https://xn--bcher-kva.example/hook`. A host
  that is an IP address, public ones included, a single name such as `intranet`, a numeric last label, a user name or
  a password are refused, as are `http`, `localhost` and the names under `.localhost`, with
  `"https://8.8.8.8/…" is not an https URL on a host name.` and the refusal of `phil/url` as the previous exception; a
  URL longer than 2000 characters once percent-encoded is refused too, where its column would have cut it. A webhook
  already stored is not read again by itself: it is still posted through `NoPrivateNetworkHttpClient`.
- `phil:forms:reread-webhooks`, `RereadWebhooksCommand`, reads the webhooks stored before these rules again, with
  `Form::rereadWebhook()`: without `--write` it saves nothing and names the forms it would change; a URL the rules
  accept is kept in its canonical form, a URL they refuse is left in place and named with the reason, and the command
  fails while one is.
- An `email` field, the recipients of `Notification::to()` and those of `Form::notify()` are checked by
  `phil/email-address` instead of PHP's `FILTER_VALIDATE_EMAIL`, as in the other PHIL packages: an address whose domain
  is in another script, `andre@exemple.québec`, is accepted; a quoted part before the @, an IP address for a domain and,
  for a recipient, a space around the address are refused. Requires `phil/email-address` 0.1.

## 0.3.0-alpha - 2026-12-01

### Added

- `EmailNotifier` handles a Mailer transport past the limit of its own `rate_limiter` as a refusal of the transport: the
  other emails of the entry are still tried, and `NotificationFailed` is thrown once they are, where the limiter's
  exception stopped the notifier at the first email. See [Notifications](doc/notifications.md#email).

### Changed

- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.

### Security

- Requires `phil/spam-protection-bundle` 0.3.2-alpha, which keeps the nonce of a token out of its lock and cache keys
  and derives the key of the counts per client by HKDF, and no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.

## 0.2.2-alpha - 2026-11-25

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.2.1-alpha - 2026-11-24

### Changed

- The development requirements accept `phil/privacy-bundle` 0.3, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- `EmailNotifier` takes a Mailer `TransportInterface`, the service `mailer.transports`, instead of `MailerInterface`.
- `symfony/messenger` is in `require-dev`, for the test that routes `SendEmailMessage` to an asynchronous transport.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `phil/spam-protection-bundle` 0.3), and of each development requirement (`doctrine/doctrine-bundle` 3.4,
  `doctrine/persistence` 4.2, `symfony/http-client-contracts` 3.8, `symfony/stimulus-bundle` 3.8, …).

### Fixed

- `phil/spam-protection-bundle` 0.3 is accepted beside 0.1 and 0.2: the package did not install beside the version
  published on 2026-11-20.

### Security

- The digest of an entry's address was the HMAC under `digest_key` itself, `%kernel.secret%` by default, and
  phil/email-address-bundle kept the same HMAC of the same address as its fingerprint: two tables meant to keep
  pseudonyms of their own matched by a join. `HmacEmailDigester` derives its key by HKDF-SHA256 under
  `phil_forms.email_digest` (`HmacEmailDigester::USAGE`). The digests kept change: an entry kept before the update is
  no longer found by its address, for an export or an erasure, until it is digested again.
- An entry's email no longer goes through `MailerInterface`, which put a `SendEmailMessage` on the bus when the
  application routed it: the unrendered email, with the entry, its form and every value — a sealed value in clear with
  `allow_unsealed_sensitive` — in its context, kept by the Messenger transport and its failure transport. The email is
  rendered and sent in the request, through the Mailer transports.

## 0.2.0-alpha - 2026-11-18

The keys of the forms, entries and counts of places compare byte by byte on MySQL and
MariaDB, and the tables can be created on MySQL. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Added

- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event, and its `FIELDS`: the fields of
  the bundle's entities that compare byte by byte on MySQL and MariaDB.

### Changed

- On MySQL and MariaDB, `id` and `form_key` of `phil_form`, `id`, `form`, `locale`, `subject` and `email_digest` of
  `phil_form_entry`, and `form`, `field_name` and `choice` of `phil_form_choice_count` take the `utf8mb4` character set
  and the `utf8mb4_bin` collation in the schema the ORM generates, through `Infrastructure\Doctrine\BinaryKeysListener`.
  PostgreSQL and SQLite keep their default, which compares bytes already.
- `phil_form.notifications` and `phil_form_entry.sealed_fields` have no default: the bundle writes both on every row.

### Fixed

- MySQL refused to create `phil_form` and `phil_form_entry`: their JSON columns carried the literal default `'[]'`.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, the form `Contact` was found for `contact`, the
  entries of the person `Ann` were listed and erased for `ann`, and the places taken by the choice `Yes` were counted
  for `yes`.

## 0.1.1-alpha - 2026-11-17

### Changed

- It accepts `phil/spam-protection-bundle` 0.2 beside 0.1.

## 0.1.0-alpha - 2026-11-14

### Added

- `Form`, whose webhook is an `https` URL on a public host and whose `fields()` are built once while their
  definitions hold, and `Form::identifyBy()`, an email field whose address the entry keeps as `Entry::$emailDigest`,
  by `HmacEmailDigester` under the key `digest_key`; `Entry`, whose times read in UTC whatever PHP's default time
  zone, and `Entry::$subject`, who the entry is about: the identifier of the person when known, as
  `Entry::subjectKey()` keeps it — an identifier with whitespace, or longer than 255 bytes, by its SHA-256 —, from
  `CurrentSubject` — `TokenCurrentSubject` with Symfony Security —; `Field`, `FieldType`, `FormRepository`, with
  `about()`, `FormsException`, `InvalidForm` and `InvalidEntry`.
- `FieldType::BirthDate`, a date not after the day the entry comes nor more than 130 years before it, refused as
  `birth_date`; its ages, `Field::$minAge` and `Field::$maxAge` (`min_age`, `max_age`, 0 to 130, inclusive), counted
  in full years by `Field::age()` on `Field::$referenceDate` (`reference_date`) or the day the entry comes, refused as
  `too_young` or `too_old` with the age as `%age%`, a person born on 29 February a year older on 1 March of a common
  year; `Field::errorParameters()`; choices of 1 to 255 characters, at most 500.
- Questions asked under a condition: `Field::$shownWhen`, a condition whose JSON is a subset of JsonLogic, read by the
  port `ConditionEvaluator` — `BasicConditions`, `==`, `!=` and `in` on one field, the default —, checked against
  the types of the fields before it by `Form::define()`, and `Form::holds()`; a field asked when its condition holds
  and every field it reads was asked, a field not asked keeping no value; `phil/form-logic` suggested, whose
  `JsonLogicConditions` reads its whole subset.
- `BasicConditions` reads `!=` as JsonLogic and `phil/form-logic` do: a field left empty is not `"Blue"`, so the
  condition holds; a field not asked still satisfies no condition.
- Tiers: `Field::$tiers`, `Field::isFor()`, `Form::fieldsFor()`, the `$tiers` of `Form::accept()`, `Form::submit()`
  and `Submissions::submit()`, and the option `tiers` of `EntryType`.
- Disqualifying choices: `Field::$disqualifying` and `Field::disqualification()`, the entry refused as
  `disqualified`, the form's message on the field of the page.
- Places in choices: `Field::$capacities` and `Field::capacity()`, the port `ChoicePlaces`, implemented by
  `DoctrineFormRepository` on the table `phil_form_choice_count` (`ChoiceCount`), counted in one statement under
  the capacity and given back when an entry is refused, cannot be kept or is removed; the entry refused as `full`,
  `Submissions::fullChoices()`, and the option `full_choices` of `EntryType`, the choices offered disabled.
- Other notifications: `Notification`, its recipients, its subject with `{field}` placeholders and its condition,
  `Form::notifyAlso()` and `Form::notifications()`, at most 20, kept in the column `notifications`.
- Sensitive fields: `Field::$sensitive`, never sent by email or webhook — `data.withheld` names them —, sealed by the
  port `FieldSealer`, `Entry::$sealed`, `Entry::context()`, `SealedValues` and `UnreadableValue`;
  `KeyManagementFieldSealer`, the default sealer, on the envelope encryption of Symfony's KeyManagement component
  (`phil_forms.sealing.key` and `sealing.kms`, `symfony/key-management` suggested), its values `phs1.<key>.<envelope>`,
  wired by `FieldSealerPass`, which stops the container when the component or its client is missing. Without a
  sealer, a form with a sensitive field is refused by `EntryType` and `Form::submit()` — `Form::checkSealing()`,
  `UnsealedSensitiveField`, whose message says what to configure —, unless `allow_unsealed_sensitive` is true.
- `Submissions`, which takes a required `ClockInterface` and an `EmailDigester`, then the optional
  `ConditionEvaluator`, `FieldSealer`, `ChoicePlaces` and whether sensitive values may be kept as sent, and whose
  `submit()` takes the subject and the tiers; a notifier's error of any kind is logged, its class and message without
  the values, and the other notifiers still run. `Retention`, `EntryNotifier` and `NotificationFailed`.
- `DoctrineFormRepository`.
- `PhilFormsBundle`, extension alias `phil_forms`, keys `sender`, `subject_prefix`, `webhook_secret`, `template`,
  `digest_key`, `allow_unsealed_sensitive` and `sealing`, whose `key` and `kms` take null or a non-empty text;
  `NOTIFIER_TAG`; the bundle wires the container's `clock` service, through `FormsServices`.
- `EntryType`, `FormController` and its route.
- Conditions applied in the browser when `phil/form-logic` is installed: `LogicSteps`, the conditions of the fields a
  page shows as the steps of that library's Stimulus controller, a field shown only when the fields its condition
  reads are; `EntryType`, built with `$browserConditions` and the `ConditionEvaluator`, names each conditional row in
  `data-form-logic-field` and gives its view `phil_form_logic_steps`, which `_form.html.twig` writes on the form with
  the controller; without the library, or without conditions, the page is rendered as before. The browser suite of
  the page, under Panther.
- `EmailNotifier`, which also sends the other notifications whose condition holds, every email tried, and
  `WebhookNotifier`, with a required `ClockInterface`, posting through the service
  `phil_forms.webhook_client`, `NoPrivateNetworkHttpClient` when `symfony/http-client` is installed.
- `PurgeEntriesCommand`.
- Templates and translations, English and French.
- The Flex recipe, `recipe/0.1`: the bundle registered, `config/packages/phil_forms.yaml` with the defaults and
  `config/routes/phil_forms.yaml`, the pages under `/forms`.
- `FormEntriesPrivacy`, the module `forms` of `phil/privacy-bundle`'s access and erasure answers, sealed values
  opened or listed under `unreadable`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
