# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/follow-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.2-alpha.

### Security

- Requires `phil/notifications-bundle` 0.10.0-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.3.1-alpha - 2026-12-29

### Security

- Requires `phil/notifications-bundle` 0.9.0-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.3.0-alpha - 2026-12-26

### Added

- `phil_follow.user_blocks` names the service of `phil/user-blocks` whose measures the bundle follows: a block refuses
  the follows and the mutual relationships between two members and ends those they had, and no one is notified of the
  activity of a member they block, ignore or mute. See [Blocks](doc/following.md#blocks).
- `phil:follow:sever-blocked` ends the follows, the mutual relationships and the requests between members one of whom
  blocked the other before `user_blocks` was set; `--dry-run` counts them. See [Blocks](doc/following.md#blocks).
- The port `MemberInteractions`, for an application that keeps its blocks elsewhere.

### Changed

- Takes `phil/privacy-bundle` 0.6.4, its latest security fix, in development, and refuses the earlier versions when
  installed.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.4.

### Fixed

- The export of a member's data gives the level and the preferences by event of the requests they sent that still wait:
  only the follows already accepted had them.

### Security

- Requires `phil/notifications-bundle` 0.8.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.5-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.
- Requires `phil/notifications-bundle` 0.7.2-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.2.4-alpha - 2026-12-16

### Changed

- The development requirements take `phil/privacy-bundle` 0.6, the minor version published on 2026-12-11, and no earlier
  one.

### Security

- Requires `symfony/http-foundation` and `symfony/routing` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`.
- Requires `phil/notifications-bundle` 0.7.0-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.2.3-alpha - 2026-12-11

### Fixed

- When the call on every channel failed, the members of the page held to the centre kept their claims without getting
  the notification, and a retry of the message left them out: every claim not yet sent is now given back, whichever
  call or read fails.

### Changed

- Requires `phil/notifications-bundle` 0.6.0-alpha, released beside this version; earlier versions are no longer
  accepted.

## 0.2.2-alpha - 2026-12-08

### Security

- Requires `phil/notifications-bundle` 0.5.2-alpha, whose installation asks for a Mercure hub 1.1.7 or later; earlier
  versions are no longer accepted.

## 0.2.1-alpha - 2026-12-02

### Fixed

- Each plural of the catalogue `phil_notifications+intl-icu` (`follow.activity.body`, `follow.activity_quiet.body`)
  names the category `one` beside its exact `=1`, as the plural rules of English and French ask for whole numbers and as
  a translation tool looks for; the text of `=1` stays, and `one` takes the singular.

### Security

- The erasure of `FollowPrivacy` also deletes the activities on the member's own subject and the marks the other
  members keep of it: their rows held the member's identifier after the erasure. `ActivityRepository::eraseMember()`
  and `DeliveryRepository::eraseMember()` take the member's subject, as `FollowRepository::eraseMember()` does. A test
  reads the erasure in the raw rows with `AssertsRawErasure` of `phil/privacy-bundle`.

## 0.2.0-alpha - 2026-12-01

### Changed

- Requires `phil/notifications-bundle` 0.5, the minor version published on 2026-12-01, and no earlier one.
- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires Symfony 8.2.0 stable.
- The schedule `phil_follow` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_follow` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, sends a missed run once, and runs under the lock `scheduler_phil_follow`
  of `lock.factory` when that service exists. The application's own `scheduler.schedules.phil_follow` passes over these
  options; the doc says how to share the pool and the lock between hosts.
- Suggests `ext-intl`, with which the translator formats the ICU messages of the labels that follow a count.

### Removed

- `schedule.lock_factory` and `schedule.state_pool`, and the matching arguments of `FollowSchedule`:
  `scheduler.schedules.phil_follow` sets the lock and the pool of the schedule. The development requirements drop
  `symfony/lock` and `symfony/cache-contracts`.

### Fixed

- The labels that follow a count (`followers.title`, `follow.activity.body`, `follow.activity_quiet.body`) are ICU
  messages of the catalogues `phil_follow+intl-icu` and `phil_notifications+intl-icu`, given `{count}`: a count of 0 no
  longer makes the translator throw an `InvalidArgumentException`, which answered 500, and French puts 0 and a fraction
  in the singular, as its plural rules ask. A number is printed in the format of the locale (`1,000,000`, `1 000 000`).
  An application that overrides one of these keys moves it to its own `+intl-icu` catalogue of the same domain, in ICU
  MessageFormat.

## 0.1.0-alpha - 2026-11-24

### Added

- `Follows`: a member follows a subject — a type and an identifier — at the level `watching`, `mentions`, `ignoring`
  or `custom`, with a level for each kind of event at the custom level; changes the level, stops following, sees the
  subject, and lists their own follows a page at a time. Following a member tells them with `follow.followed`.
- The inheritance: `SubjectParents` names the parents of a subject, nearest first, up to `inheritance.max_depth`; the
  nearest follow decides, so that ignoring a subject wins over watching its parent.
- `FollowAccess`, asked when a member follows and for each page of followers an activity is sent to; required with
  Symfony Security, `OpenAccess` for an application whose subjects are all public.
- The requests: `FollowApproval` names the approver of a locked subject; following it makes a request, told with
  `follow.requested`, that `FollowRequests` accepts — `follow.accepted` —, rejects or withdraws.
- `Mutuals`, with `mutual.enabled`: mutual relationships beside one-way following, asked and accepted through the same
  requests, joined at once when both ask, each member then following the other unless they chose a level; stopping to
  follow keeps the relationship.
- `AutoFollow`, with `auto_follow.created` and `auto_follow.replied`: following what a member creates or replies to.
- `Activities::publish()` and `FanOutActivity`: an activity kept once by identifier, sent to the followers of its subject
  and parents through `Notifications::send()` of phil/notifications-bundle, a page of `batch_size` members at a time in
  seven queries, each delivery claimed per activity and member so that a retry sends to no one twice, the claims given
  back when the call fails.
- The hold until seen, `email.once_until_seen` and `email.resend_after`: after a `follow.activity`, the next activities
  of the subject are `follow.activity_quiet`, kept to the centre, until the member sees the subject or the delay ends.
- The notification types `follow.activity`, `follow.activity_quiet`, `follow.requested`, `follow.accepted` and
  `follow.followed`, declared in `phil_notifications.types` and translated in English and French; the digest of
  phil/notifications-bundle collects them.
- `Followers`: the followers of a subject and their count, which a member who hides them shows to themselves alone.
- The tables `phil_follows`, `phil_follow_requests`, `phil_follow_mutuals`, `phil_follow_activities`,
  `phil_follow_deliveries`, `phil_follow_unseen` and `phil_follow_visibility`, through DBAL, their instants in
  `datetime_utc_immutable` columns, added to the ORM's schema by `FollowSchemaListener`.
- `PurgeFollowRecords` and the schedule `phil_follow`, with a lock and a state when `lock.factory` and `cache.app`
  exist: the activities past `retention.activity_days`, their claims and the old marks deleted every day.
- `FollowPrivacy`: a member's follows, requests, relationships and choice exported, and everything erased, through the
  contracts of phil/privacy-bundle.
- The templates `follow_button`, `requests`, `followers`, `visibility`, `mutual` and `stopped`, their Twig functions,
  and their forms without JavaScript, checked by a signed address and the stateless CSRF token `phil_follow`.
- The documentation in `doc/`, one file per topic, indexed by the README, with how an application composes a home page.
- The Flex recipe, in `recipe/0.1`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
