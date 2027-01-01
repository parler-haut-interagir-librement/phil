# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/calendar-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.0-alpha.

### Added

- The view `auto` of `<twig:PhilCalendar:Calendar />`: the month on a wide screen, and on a narrow one the list of the
  dates to come, without JavaScript; every other view stays a link away. Without a date, the list goes from today to the
  end of next month; with one, it is that of the month. It needs the views `month` and `list` offered, and asks for the
  events twice. `Period::coming()` and `CalendarViews::coming()` give the period of that list.
- In the month, an event names its days to a screen reader, which met it after the seven days of its week.

### Changed

- Accepts `phil/doctrine-behaviours` 0.5, the minor version its main branch opens, as well as 0.4.
- The development requirements accept `phil/almanac` 0.3, the minor version its main branch opens, as well as 0.2.

### Fixed

- In the month, the events no longer cover the numbers of the days they fall on, nor the "more" of a full day.
- The stylesheet reads the tokens PHIL UX declares: ten of the names it read do not exist, so that the days of the other
  months and today stayed white on a dark page.
- On a narrow screen, the titles of the list keep the size of the text: they were reduced as those of the month are.
- The titles of the events are aligned to the start, in bars 24 pixels high in the grids, where the buttons of PHIL UX
  centred them in bars of 44.
- The documentation installs the recipes of the kit one at a time, and says that `symfony/http-client` is needed: its
  command named several at once, which `ux:install` refuses.
- The month, the week and the day keep their layout under a Content-Security-Policy without `unsafe-inline`: the places of
  their items were inline styles, which the browser refused. They are data attributes the stylesheet reads;
  `TimeGrid::elapsed()` writes those of the hours. An application that copied `_month` or `_time` takes the new ones.
- In the week and the shared day, a long title or label no longer moves its row out of line with the columns.

## 0.5.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; it stops if two of them differ by final spaces only. See
[Upgrading from 0.4](doc/installation.md#upgrading-from-04). On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, `ann` no longer reads, changes nor erases the attendances, the choices, the proposals and the
  feed of `Ann`, and the hosts and the listings of venues that differ by case are told apart: these columns set no
  collation, so that they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.
- The choice of a tag is never read for a tag that differs by final spaces only, which `utf8mb4_bin` ignores.

### Changed

- **Break**: `AttendanceRepository` gains `countByOccurrence()`: a store of your own implements it, and its `count()` and
  `attendees()` take a member who signed up both for an occurrence and for every one once.

### Fixed

- A member no longer signs up for every occurrence of an event when one still to come is full: the capacity was compared
  to those of every occurrence only, so that a date taken by those who had signed up for it alone went over its
  capacity. `placesLeft()` of an event gives the places of its fullest occurrence still to come. An event that does not
  repeat is held the same way.
- A member who signed up both for an occurrence and for every one takes one place in it, and is listed once: they took
  two, and another was refused while a place was left.

## 0.4.1-alpha - 2026-12-26

### Changed

- The development requirements take `phil/ux-kit-bundle` 0.11, the minor version released with it, and no earlier one.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- `EventType` opens for an event in any time zone. Given `EventDraft::of()` of an event outside UTC, it threw a
  `LogicException` before it was shown; the start and the end are now shown on the wall clock of the event's time zone.
- A member who signed up for one date of a series keeps it in their calendar and in their feed when it moves, at its new
  times. It disappeared from both, and a date moved onto the start of another one appeared to those who had signed up
  for the other only.

## 0.4.0-alpha - 2026-12-22

### Added

- Reports made visible. `Event::sequence()` counts an event's revisions — each change of its times, time zone, rule,
  dates added or taken away, status or of one of its occurrences — and both iCalendar feeds write it as `SEQUENCE`
  (RFC 5545 §3.8.7.4), for a subscribed calendar to take the new version over the one it holds.
- One occurrence of a series moved or cancelled on its own: `Event::moveOccurrence()`, `cancelOccurrence()`,
  `reinstateOccurrence()`, `changedOccurrences()` and `occurrenceAt()`, the first three on `Calendar` too, which
  saves the event, and `Event::repeats()`; 500 at most, `Event::CHANGED_OCCURRENCES`. A cancelled occurrence stays
  listed, said cancelled on the page; a moved one is listed where it is now and keeps its identifier, its page and its
  attendees. The calendar's feed writes each after its series, a `VEVENT` with the same `UID` and a `RECURRENCE-ID`; a
  member's feed writes it at its new times, or `STATUS:CANCELLED`.
- `Occurrence` has a status — `SCHEDULED`, `MOVED` or `CANCELLED` —, `previousStart`, `recurrenceId()`, `isMoved()`
  and `isCancelled()`.
- `Event::previousStart()`: where a published event started before its start last moved. The schema.org data says
  `EventRescheduled` with its `previousStartDate`, for the event and for an occurrence moved on its own;
  `EventSchema::ofOccurrence()`, and `calendar_event_schema` and `calendar_event_json_ld` given an occurrence, write one
  occurrence with its own status.
- Three columns on `phil_calendar_event`, for the application's migrations: `occurrence_changes` (JSON, nullable),
  `sequence` (integer, 0 by default) and `previous_starts_at` (`datetime_utc_immutable`, nullable).

### Changed

- `Occurrence::id()` is made of the start its rule gives the occurrence, the same once it moved; an attendance is kept
  under that start. An attendance to a cancelled occurrence is refused as `cancelled`.

- The development requirements take `phil/structured-data` 0.2, the minor version published on 2026-12-18, and no
  earlier one.
- The button of the view shown takes the `primary` variant of the new Button of `phil/ux-kit-bundle`, which replaces
  `default`.
- The development requirements take `phil/ux-kit-bundle` 0.10, the minor version released with it, and no earlier one.
- The entities `Attendance`, `EventHost` and `PersonalFeedToken`, which never change once written, are read-only for
  the ORM: it no longer compares them at each flush.
- A test holds the page of a period to its number of queries, so that no query is added for each row. The development
  requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Fixed

- The end of the period asked for stays excluded around a change of time, when the clock runs in a timezone that has
  one: it was an hour off.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.
- Requires `phil/recurrence-bundle` 0.2.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.2-alpha - 2026-12-18

### Changed

- The development requirements take `phil/paged-media` 0.2, the minor version published on 2026-12-16, and no earlier
  one.
- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

### Security

- Refuses `symfony/routing` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/doctrine-behaviours` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.1-alpha - 2026-12-16

### Security

- Requires `symfony/form`, `symfony/http-foundation`, `symfony/validator` and `symfony/workflow` 8.2.2; refuses
  `symfony/ux-live-component` before 3.9.1 when installed: the security releases of Symfony and Symfony UX of 2026-12-16
  fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/form`
  `CVE-2026-151734` and `CVE-2026-149616`; `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high),
  `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and
  `CVE-2026-150267`; `symfony/ux-live-component` `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`,
  `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and `CVE-2026-153407`; `symfony/validator` `CVE-2026-151738`
  (high); `symfony/workflow` `CVE-2026-151742`.
- Requires `phil/recurrence-bundle` 0.2.2-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.0-alpha - 2026-12-15

### Added

- Reminders in the iCalendar feeds: the `reminders` option gives every event that is not cancelled a `VALARM` so many
  minutes before its start or before its end, `TRIGGER;RELATED=END` (RFC 5545 §3.8.6.3), from 0 to 40,320 minutes;
  `Reminder::beforeStart()` and `Reminder::beforeEnd()`, and the `$reminders` argument of `ICalendar::of()`,
  `ICalendar::ofOccurrences()` and `ICalendarResponse`, for an application's own file. The reminders are in the entity
  tag of both feeds.

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.2.3-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-live-component`, `symfony/ux-twig-component`), for its
  hardening of the requests the components answer; earlier versions are no longer accepted, even where they are
  optional: the conflict rises from 3.8.1 to 3.9.

### Changed

- Requires `phil/doctrine-behaviours` 0.4.0-alpha, released beside this version; earlier versions are no longer
  accepted.

## 0.2.2-alpha - 2026-12-08

### Security

- Requires `phil/doctrine-behaviours` 0.3.2-alpha, whose `Tree::children()` and `Tree::descendants()` escape the
  wildcards of the path they read under; earlier versions are no longer accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.
- `Event::schedule()` no longer reads the system's time for the start and the end it sets right after: the event is
  built on the moments given.

## 0.2.1-alpha - 2026-12-02

### Changed

- `symfony/translation` is required, no longer suggested: its `LocaleSwitcher`, whose locale the dates and times of the
  Twig extension follow when given none, is always there to give the page its locale back after a sub-request. PHP's
  default locale serves only an application that turns the translator off.

### Fixed

- The dates and times of the Twig extension — `occurrence_when`, `calendar_days`, `calendar_title`,
  `calendar_format`, `calendar_time`, `calendar_hour` — without a locale are written in the current locale of
  Symfony's `LocaleSwitcher`, and in PHP's default locale only without one: a sub-request in another language, which
  leaves PHP's default locale behind, no longer changes the language of the rest of the page.

## 0.2.0-alpha - 2026-12-01

### Changed

- Requires `phil/recurrence-bundle` 0.2, the minor version published on 2026-12-01, and no earlier one.
- The `rule` column of an event names no type: `phil/recurrence-bundle` maps a `RecurrenceRule` property to
  `phil_rrule`.
- The workflow `phil_calendar_proposal` no longer dispatches `workflow.announce`, which asked every guard of the
  transitions enabled after each transition, the application's included, with no one listening.
  `phil_calendar.workflow_announce: true` dispatches it again; every other event of `symfony/workflow` is dispatched as
  before. `Proposals` takes the flag after the dispatcher.
- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.

### Fixed

- The printed months and weekdays only have their first letter made a capital, by the rules of the reader's language,
  through `symfony/string`, now required: `Segunda-feira` in Portuguese rather than `Segunda-Feira`, `İyun 2026` in
  Azerbaijani rather than `Iyun 2026`.

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-25

### Added

- `LiveRequestsTest`: the component through the requests of LiveComponent 3.8.1, which serves it under its name only,
  renders nothing of it on a 422 raised before its action, and answers a redirection without `X-Live-Url`.

### Changed

- The development requirements accept `phil/privacy-bundle` 0.3 and `phil/ux-kit` 0.6, the minor versions of their main
  branches and no earlier one, so that the package installs on its own beside those packages.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `phil/doctrine-behaviours`
  0.3, `symfony/event-dispatcher-contracts` 3.8, …), and of each development requirement (`symfony/ux-live-component`
  3.8.1, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8, …):
  `symfony/ux-live-component` 3.8.1 fixes CVE-2026-133774 and CVE-2026-133778.
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

### Security

- Conflicts with `symfony/ux-live-component` before 3.8.1, which fixes the advisories of 2026-11-24: a batched request
  without an action that rendered a component past its `#[IsGranted]`, and a component of its own route still reached
  through `/_components`. The development requirements take it at 3.8.1 and `symfony/ux-twig-component` at 3.8.

## 0.1.0-alpha - 2026-11-20

### Added

- The entities `Event` and `EventHost`, the value `Occurrence`, `InvalidEvent` and the port `EventRepository`. `Event`
  keeps its recurrence and the end of its series with what they were read from, and reads them again only once the rule,
  the times, the time zone, the occurrences taken away or the dates added change; the end of an occurrence is worked out
  without reading the event's times again. `Event::repeat()` keeps the occurrences taken away when the rule is the same.
  `Event::occurrences()` reads the rule from just before the period, so the cost of a period does not grow with the
  event's age. `Event::seriesEndsAt()` of a rule that ends on a date, with no count, is read back from that date.
  The columns `starts_at`, `ends_at` and `series_ends_at` have the DBAL type `datetime_utc_immutable`, written and
  read back in UTC whatever the time zone of PHP; the SQL is that of a `DATETIME`, so a table created before needs no
  migration, but rows written while PHP ran in another time zone than UTC are converted once to UTC.
  `Event::addDate()`, `removeDate()` and `addedDates()`: occurrences added as `RDATE` does, 1,000 at most, after the
  start, of the event's length, kept whatever the rule, in the column `added_dates`; the end of the series is that of
  the rule or of the last date added. An event's image refuses a path a browser reads as another host's,
  `/\\host/x.png`, and any backslash, in the entity and in `EventDraft`. Its page and its image are read by `phil/url`
  and kept normalised; an address on an IP or on `localhost` is refused.
- `Calendar`, `EventDraft` and `ICalendar`, which writes an event's dates added as `RDATE`, and schema.org data that
  counts them in its schedule; `ICalendar::ofOccurrences()`, occurrences on their own, each a `VEVENT` of its own times
  and its own `UID`, with the page of its date. `Calendar::events()`: the events with an occurrence in a period, each
  read as far as its first one. Both draw on `ExpansionBudget`, shared by every list of a request — views, feeds, a
  member's calendar, the printed months — and reset between requests by `kernel.reset`: so many occurrences and so many
  repeating events read, `phil_calendar.budget.occurrences` (10,000) and `budget.expansions` (500); past it, the events
  left are not read, `Calendar::isCut()` says so, and the stop is logged once as a warning on the `phil_calendar`
  channel. A request of thousands of rules that never match is held to a bounded time. `Calendar::occurrences()` and
  `ICalendar` gather their lists without copying them for each event, and `ICalendar` keeps the control characters it
  leaves out in a constant.
- Views laid out in PHP, `Application\View`: `CalendarView`, `Period`, `Item` and its sources `EventItems`,
  `AlmanacItems` and `Items`; `MonthGrid`, `TimeGrid` with `Resources`, `Agenda` and `DaySpan`; for a member,
  `CalendarViews` and `Items` take the events of their own calendar, `EventItems::itemsOf()`. The month's grid counts
  each item's days once and gives the item only to the weeks it covers; `Period::dayNumber()` counts without building a
  date, `Item::firstDayNumber()` and `lastDayNumber()` give an item's days as numbers, and `TimeGrid` counts a day's
  number once.
- `DoctrineEventRepository`; `EventRepository::hostsOfEach()`: the hosts of a view's events in one query; the venues
  joined to the events.
- Venues: `Venue` on `phil_calendar_venue` — a place of the calendar's own or a listing of the directory —,
  `VenueRepository` and `DoctrineVenueRepository`, `Venues`, `VenueDraft` and `VenueType`; an event's `venue` and
  `image`, in its draft and its form.
- Tags in the taxonomy: the port `EventTagging`, its adapter `TaxonomyEventTagging` wired when
  `phil/taxonomy-bundle` registers its taxonomy, `Calendar::remove()` and `Calendar::refreshTags()`,
  `EventRepository::all()`, and `phil:calendar:refresh-tags`; a tag is up to 100 characters, as in the taxonomy.
- The almanac's dates among the events, `AlmanacItems`, and made events, `AlmanacImport` and
  `phil:calendar:import-almanac`, with `phil/almanac-bundle`. Both take the almanac or a closure that gives it; the
  bundle passes a closure, so a long-lived worker sees the dates stored since it started. `AlmanacItems` gives no
  item for a period the almanac cannot compute.
- `PhilCalendarBundle`, extension alias `phil_calendar`, keys `default_timezone`, `name`, `first_weekday`,
  `kit_subdirectory`, `budget` and `privacy_member_kind`. With AssetMapperBundle registered, the paths of the controller,
  `@phil/calendar-bundle/`, and of the stylesheet, `phil-calendar/`, are written in the `asset_mapper` extension;
  without it, nothing is. The
  clock is required: `CalendarComponent` and `CalendarFeedController` take a `ClockInterface` before their optional
  arguments, and the bundle wires the container's `clock` service, without falling back to the system's time.
- `EventType` and `TagsTransformer`, which keeps each tag once; the field *Places*, an event's capacity.
- Translations of events and venues: `EventTranslation` and `VenueTranslation` on the translations of
  `phil/doctrine-behaviours`, `EventTexts` and `EventTextSet`, and `phil_calendar.translations.locales`; the views,
  schema.org data and the Twig function `calendar_texts` in the reader's locale, a translation served whole.
- Attendees: `Attendance`, `AttendanceRepository` and `DoctrineAttendanceRepository`, which counts and lists with
  DBAL; `Attendees`, an event's capacity, `AttendanceRefused` and the port `AttendancePolicy`, where paid attendance
  plugs in; `Member`. `created_at` has the DBAL type `datetime_utc_immutable`, like the event's times.
- A member's calendar, `PersonalCalendar`: the occurrences they attend, host and follow, less those they hide, in one
  period and one query of hosts. `CalendarChoices`, `MemberChoices`, `CalendarChoice` on `phil_calendar_choice`,
  `ChoiceSource`, `InvalidChoice` and the port `CalendarChoiceRepository`: the hosts' calendars, tags, venues and events
  a member follows or hides, 200 at most, chosen at a moment in UTC; `CalendarChoiceType`, `CalendarChoiceDraft`, the
  template `calendar/_choices.html.twig` on the Card, Badge and Button recipes, and the Twig function
  `calendar_choices`. `PersonalFeeds`, `PersonalFeedToken` on `phil_calendar_feed_token` and the port
  `PersonalFeedTokenRepository`: a secret per member, kept as its SHA-256 digest, revoked by the next or by
  `revoke()`; `PersonalFeedController` and the route `phil_calendar_personal_ics`, a private answer, `404` for a secret
  malformed, unknown or revoked. `CalendarPrivacy`, with `phil/privacy-bundle`: a member's choices, feed, attendances
  and proposals exported, and erased; `EventRepository::proposalsOf()` and `forgetProposer()`,
  `AttendanceRepository::forgetMember()`, `Event::forgetProposer()`; members' proposals, `Proposals`, on the state machine
  `phil_calendar_proposal` of `symfony/workflow`, `ProposalWorkflow`; a proposal stays out of the calendar until it is
  approved.
- A page of its own for an occurrence, `Event::linkDate()`, followed by the views; the calendar printed a month per
  page, `PrintableCalendar`, by the calendar template of `phil/paged-media`.
- The Twig functions `calendar_personal`, `calendar_attendance`, `calendar_places_left` and `calendar_attends`.
- `CalendarExtension`, which keeps one ICU formatter per language, style, time zone and pattern, 64 at most, and the
  Twig functions `calendar_event_schema`, schema.org data for JSON-LD, and `calendar_event_json_ld`, which adds the
  event to the page's graph of phil/structured-data-bundle when that bundle is installed, and prints its own script
  element otherwise.
- The calendar on a page: the Live Component `PhilCalendar:Calendar` in five views, its templates drawn with the
  Popover, Badge, Card, Button, ButtonGroup and Empty recipes of the PHIL UX kit, named by `phil_calendar_kit()`,
  `KitComponents` and `KitSubdirectoryPass` after the components subdirectory of the Symfony UX Toolkit, the Stimulus
  controller `calendar` and `assets/styles/calendar.css`, with its own text for screen readers; `CalendarViews` and
  `HostLabels`; the Twig filters and functions `calendar_days`, `calendar_title`, `calendar_format`, `calendar_time`,
  `calendar_hour` and `calendar_link`. `CalendarComponent` takes a date more than 100 years from today as today, so a
  crafted `?date=9999-11-01` cannot make every endless event unroll; its prop `member`, not writable, shows a member's
  own calendar, and a note says when the budget of the request cut the period. The controller is fetched lazily.
- `CalendarFeedController` and `ICalendarResponse`, with the routes of `config/routes.php`. The feed gathers the
  events, not their occurrences, answers with an `ETag` of the events and their versions,
  `Cache-Control: public, no-cache`, and `304 Not Modified` to a client that sends it back, and writes a rule's
  `UNTIL` of the start's kind, as RFC 5545 asks: a UTC time next to a timed `DTSTART`, a day next to whole days.
- The labels in English and French, in `translations/`.
- The Flex recipe in `recipe/0.1`: the bundle registered, `config/packages/phil_calendar.yaml` with the time zone and
  first weekday of a new calendar, and the routes under `/calendar`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
