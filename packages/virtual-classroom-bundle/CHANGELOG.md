# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/virtual-classroom-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.10-alpha.

### Changed

- The development requirements take `phil/courses-bundle` 0.11, the minor version its main branch opens, and no earlier
  one.

### Security

- Refuses `phil/courses-bundle` before 0.11: the erasure of a person left their enrollments, their progress and their
  requests for a second chance. Run its migration, then the erasures again.

## 0.1.9-alpha - 2026-12-29

### Changed

- The development requirements take `phil/courses-bundle` 0.10, the minor version its main branch opens, and no earlier
  one.

### Security

- Refuses `phil/courses-bundle` before 0.10: on MySQL and MariaDB, those versions took two learners whose identifiers
  differ by case for one. Run its migration on MySQL and MariaDB.

## 0.1.8-alpha - 2026-12-26

### Changed

- The documentation asks for BigBlueButton 3.0.41 or 4.0.3 at least, which fix a leak of presentations between rooms,
  and says that those versions no longer send the attendance nor the recordings ready to an internal address.
- The development requirements take `phil/courses-bundle` 0.9, the minor version its main branch opens, and no earlier
  one.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Security

- Refuses `phil/courses-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.1.7-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/security-core` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.1.6-alpha - 2026-12-16

### Changed

- Requires `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.
- The development requirements take `phil/courses-bundle` 0.7 and `phil/privacy-bundle` 0.6, the minor versions
  published on 2026-12-11, and no earlier ones.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.5-alpha - 2026-12-11

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.4-alpha - 2026-12-08

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- `WebhookController` reads a notification with `RequestBody::read()` of phil/safe-http: a `Content-Length` past
  `MAX_BYTES` is read as text, so that a length too long for an integer is refused before a byte is read as well, and
  the body is read to one byte past the ceiling and no further. Requires `phil/safe-http` 0.3.0-alpha.

## 0.1.3-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/courses-bundle` 0.6 and `phil/privacy-bundle` 0.4, the minor versions of
  their main branches and no earlier one, so that the package installs on its own beside those bundles.

### Security

- Requires `phil/virtual-classroom` 0.1.2-alpha, which no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-11-29

### Security

- `WebhookController` checked its ceiling of 1 MiB after reading the whole body when no `Content-Length` was sent. It
  reads the stream to one byte past the ceiling and no further, and answers `413` beyond it.

## 0.1.1-alpha - 2026-11-24

### Changed

- The development requirements accept `phil/courses-bundle` 0.3 and `phil/privacy-bundle` 0.3, the minor versions of
  their main branches and no earlier one, so that the package installs on its own beside those bundles.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `symfony/service-contracts` 3.8), and of each
  development requirement (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4).

### Security

- The Flex recipe wrote into `.env` an example value of `BBB_SECRET`. The recipe writes the variable empty, with a
  comment on where to find the secret of the server, and the service of a BigBlueButton or self-hosted Jitsi server
  refuses a secret that begins with `change-me` or `changeme` when it is built
  (`Infrastructure\DependencyInjection\ServerSecret`).
- The proofs of the webhook addresses were the HMAC under `webhook_secret` itself, `%kernel.secret%` by default,
  which other bundles keyed their own hashes with. `WebhookSigner` derives its key by HKDF-SHA256 under
  `phil_virtual_classroom.webhook_address` (`WebhookSigner::USAGE`). An address given to a server before the update is
  refused as an unknown one.

## 0.1.0-alpha - 2026-11-20

### Added

- `Domain\Model\Room` — identifier, provider, title, recording, longest run, owner, status, session key, and when it
  was scheduled, opened and ended — and `Domain\Status\RoomStatus` (scheduled, open, ended); the exceptions
  `UnknownRoom`, `RoomClosed`, `UnknownProvider` and `InvalidRoom`, all `ClassroomException`; the events
  `ClassroomOpened`, `ClassroomEnded`, `ParticipantArrived`, `ParticipantDeparted`, `RecordingAvailable` and
  `AttendanceUpdated`, identifiers only.
- `Application\Classrooms`: `schedule()` on a provider, the default one by default, with an owner; `joinUrl()`, the
  room opened on its server at the first join with its callbacks; `end()`, on the server when it can, the open stays
  closed; `sync()`, the arrivals and departures noted from the server's presences, a room the server no longer knows
  ended, the recordings of a recorded room listed; `receive()`, the events of a notification applied, those of another
  room than its address refused, those of unknown rooms or of another provider ignored, a stay reported after the end
  closed with the room; `attendance()`, an `AttendeeReport` per participant from the room's opening — or first arrival
  — to its end; `recordings()`.
- `Application\Providers`, the servers of the configuration built when first asked for; `Application\WebhookSigner`,
  the HMAC-SHA-256 proof of each address of the webhook, per provider, room and channel; the ports
  `Application\Contract\ClassroomStore`, `CurrentParticipant` and `CallbackUrls`.
- `Infrastructure\Dbal\DbalClassroomStore` and `ClassroomTables`: three tables under a configurable prefix, the
  identifiers in `utf8mb4_bin` on MySQL and MariaDB and in the `C` collation on PostgreSQL, the moments as Unix
  timestamps, an arrival within a known stay beginning none; `ClassroomSchemaListener` for the schema the ORM
  generates; `InMemoryClassroomStore`, emptied between requests.
- `Infrastructure\Http\JoinController`: a redirection 303 to the participant's link, never cached, without referrer;
  403, 404, 410 and 503 with `Retry-After`. `WebhookController`: the proof checked, 1 MiB at most, 401 for a notification
  the provider refuses, 204 otherwise. The routes in `config/routes.php`.
- `Infrastructure\Routing\RoutedCallbackUrls`, the absolute addresses of the end and of the signed events of a room,
  none on `localhost` unless allowed; `Infrastructure\Security\SecurityCurrentParticipant`, the authenticated user by
  their identifier, a moderator by a configurable role, an e-mail address naming nobody.
- `Infrastructure\Courses\VirtualClassroomActivity`, the activity type `virtual_classroom` of phil/courses-bundle,
  tagged `phil_courses.activity_type` — settings `provider`, `record`, `duration`, `threshold`; the room of the
  activity scheduled at its first launch and opened in a window of its own —, and `CoursesCompletion`, the activity
  completed for each enrolled learner whose share of an ended session reaches its threshold, 75 % by default.
- `Infrastructure\Privacy\ClassroomPrivacy`, the stays of a person in the access and erasure requests of
  phil/privacy-bundle.
- The commands `phil:virtual-classroom:sync` and `phil:virtual-classroom:webhook-url`; the message `SyncRoom`,
  identifiers only, and its handler.
- The configuration: providers of type `bigbluebutton`, `jitsi`, `jaas` or `service`, the store, the connection, the
  table prefix, the clock, the HTTP client, the webhook secret, the moderator role, the participant service, the
  courses and the privacy modules.
- The benchmark `AttendanceBench`: a notification of 600 events, the report of 300 participants.
- The Flex recipe in `recipe/0.1`: the bundle, its configuration and its routes under `/virtual-classroom`.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`.
