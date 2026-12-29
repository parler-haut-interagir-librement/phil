# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/editorial-calendar-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- The calendar of `phil/editorial-calendar` with Doctrine, and its page by day, week or month, with filters by author,
  section and state, empty days, late publications, and the conflicts and gaps to check. It works without JavaScript, in
  English and French, on the layout of `phil/ux-kit-bundle`; a Stimulus controller moves an item by dragging it.
- `EditorialPlanner`: plans items, an idea before its content exists included, takes them through their states, moves
  them, and puts them in batches. A change made on an older revision is refused.
- `Publications` and the command `phil:editorial-calendar:publish`: an item, or a whole batch, published with its
  contents in one transaction, by hand or once its moment has come, and tried again after a failure.
- Events once a change is saved; a listener that fails is logged, and the page or the command goes on.
- The port `ContentPublisher`, and `TransitionHandlerPublisher`, which publishes through the handlers of
  `phil/scheduled-transitions-bundle`; the transitions of that bundle are shown in the calendar.
- The rights to see, plan and publish, by voters or through the port `CalendarAccess`: what is scheduled or published is
  changed only by who may publish. An item is judged as it was and as it would be saved, and another section or author
  gives nobody the right to publish it.
- Secret iCalendar addresses, one per account, that stop answering when the account loses the right to see the calendar.
- The ports `ContentLibrary` and `AuthorDirectory`, for the titles, the links and the names on the pages.
- Export and erasure with `phil/privacy-bundle`.
- Authors, sections, contents and accounts in `utf8mb4_bin` on MySQL and MariaDB, so that `ann` never has the items of
  `Ann`.
- Changes made at the same instant wait for each other on MySQL, MariaDB and PostgreSQL. A lock refused before the
  change began, as MariaDB does from 11.6.2 on with its error 1020, has the rows read again, five times at most; the
  change itself and its publisher never run twice.
- The Flex recipe, in `recipe/0.1`.
