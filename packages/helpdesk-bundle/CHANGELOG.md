# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/helpdesk-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.0-alpha.

See [Upgrading from 0.5.0](doc/installation.md#upgrading-from-050).

### Changed

- An agent reads a canned reply as it is written for the request, then sends that text. When it changed meanwhile, it is
  not sent and the page shows it again: the agent could send words they had not read. `Helpdesk::previewReply()` gives
  the text, and `replyWith()` takes its fingerprint.
- **Break**: `HelpdeskPrivacy` takes the store of the conversations as its third argument.
- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.

### Fixed

- The export of a person's data gives the requests they took part in and are no longer an agent of, under the role
  `participant`: a request assigned to someone else left it.
- The documentation installs the recipes of the kit one at a time, and says that `symfony/http-client` is needed: its
  command named several at once, which `ux:install` refuses.
- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

## 0.5.0-alpha - 2026-12-29

### Security

- On MySQL and MariaDB, whose default collation folds case and accents, `alice`, `Alice` and `álice` were one person to
  the requests: each saw the requests of the others in their list, the export of their data held them, and the erasure of
  one took the requester and the assignee of the others. The identifiers compare byte by byte once the migration has run.
- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.
- Requires `phil/conversation-bundle` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.

### Changed

- **Migration, on MySQL and MariaDB.** `requester` and `assignee` of `phil_helpdesk_ticket` take the `utf8mb4` character
  set and the `utf8mb4_bin` collation, given the connection's platform. Run `doctrine:migrations:diff`, or the statement
  of [Upgrading from 0.4](doc/installation.md#upgrading-from-04). PostgreSQL and SQLite compare bytes already.
- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.

## 0.4.0-alpha - 2026-12-26

### Added

- `Helpdesk::releaseAgent()` takes an agent who lost a role out of the requests of their queues.
- `Helpdesk::answerMail()` and `openByMail()` answer and open a request by email, once by `Message-ID`; `follow()`
  follows a message written outside the help desk.
- The title and body of the notification of an assignment, in English and French: the bundle declared its type without
  them, and the agent read `phil_helpdesk.assigned.title`.

### Changed

- **Migration.** The new table `phil_helpdesk_agent` notes the agents the help desk brings into the conversations. Fill
  it for the requests answered already. `HelpdeskTables::configure()` takes the platform as an optional second argument;
  an application that calls it gives it. See [Upgrading from 0.3](doc/installation.md#upgrading-from-03).
- **Break.** `TicketRepository` has `add()` and `change()` in place of `save()`, and `enter()`, `exit()`, `agents()` and
  `conversationsOfAgent()`; `MailThreadRepository` has `claim()`, `ofRequests()` and `forgetRequests()`.
  `HelpdeskPrivacy` takes the store of the mails as its second argument.
- **Break.** A request moved to another queue is assigned to nobody. `move()` takes who moves it as an optional third
  argument, and dispatches `TicketAssigned` with it when the request had an assignee.
- The guards and the listeners of the workflow run inside the transaction that changes the request, and a listener that
  fails undoes the change. See [the workflow](doc/requests.md#the-workflow).
- The export of a person's data has the key `mails`, the emails noted for the requests they opened, and gives the
  requests they answered as an agent under the role `agent`.
- `phil/conversation-bundle` 0.3 asks for the blocks between members: install `phil/user-blocks-bundle`, or name your own
  service. See [its configuration](https://github.com/parler-haut-interagir-librement/conversation-bundle/blob/main/doc/configuration.md#user_blocks).
- The development requirements take `phil/ux-kit-bundle` 0.11, the minor version released with it, and no earlier one.
- The development requirements take `phil/notifications-bundle` 0.8, the minor version released with it, and no earlier
  one.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/user-blocks` 0.1.

### Fixed

- Two changes at once undid each other: a request withdrawn while an agent answered was open again, one moved came back
  to its former queue, and a requester erased meanwhile came back into the row. Each change is made on the request read
  under a lock.
- An email whose handling failed halfway was answered twice, or opened a request twice, when it came back, and two
  workers with the same mail each answered. The mail is noted with its answer or its request, both or neither.
- A requester who left the conversation of their request met an error on its page and when answering, by email too. They
  read it, and answering brings them back.
- What the requester wrote in the conversation itself, on the pages of `phil/conversation-bundle` or in a live chat,
  left the request waiting. It brings the request back to the agents.
- The page of a request without a subject was titled "Requester", or nothing. It is "Request without a subject".
- The example that notes the mails sent called a method Symfony's `SentMessage` does not have. See
  [Replies by email](doc/requests.md#replies-by-email), which notes the mail before it is sent.

### Security

- An agent kept reading a request, and receiving its messages, after it moved to a queue they do not work or was given
  to someone else. The agents the help desk brought into the conversation now leave it. A request moved before the
  upgrade keeps its former agents until `releaseAgent()` is called for them.
- An agent could change a request that left their queues meanwhile. The queue is checked again on the request read under
  the lock.
- A closed request took messages written outside the help desk. Its conversation is closed too.
- The erasure of a person left the emails noted for their requests, whose identifiers may hold a name or an address.
  They are deleted, and exported.
- Refuses `phil/notifications-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.
- Showing a request no longer marks its conversation read: `RequesterController::show()` wrote the read state on a GET,
  which a link, a prefetch or a page of another site triggers. The page posts it with the CSRF token to the new route
  `phil_helpdesk_read`, `/{id}/read`, up to the last message it showed. The controller of `phil/conversation-bundle`
  posts the form as the page opens; without it, the requester uses the button "Mark as read". An application that
  overrides `request.html.twig` adds this form.
- Requires `phil/conversation-bundle` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.
  It erases the subject of a request with its requester: the agents still read it after the erasure.

## 0.3.0-alpha - 2026-12-22

### Changed

- **Break.** The pages draw the `Select` recipe of `phil/ux-kit-bundle` where they drew `NativeSelect`, which the kit
  merged into it: install `select` in place of `native-select`. The control is the same `select`, under the `data-slot`
  `select`, its options under `select-option`.
- The button that closes a request takes the `danger` variant of the new Button of `phil/ux-kit-bundle`, which
  replaces `destructive`.
- The development requirements take `phil/ux-kit-bundle` 0.10, the minor version released with it, and no earlier one.
- A test holds the lists of the requests to their number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.
- Requires `phil/conversation-bundle` 0.2.2-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.3-alpha - 2026-12-18

### Changed

- The development requirements take `phil/notifications-bundle` 0.7, the minor version published on 2026-12-16, and no
  earlier one.
- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Refuses `symfony/routing` and `symfony/security-core` before 8.2.2 when installed: the package runs them when the
  application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- Requires `phil/conversation-bundle` 0.2.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.2-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/serializer` and `symfony/workflow` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/serializer` `CVE-2026-149609`
  (high), `CVE-2026-149611` (high), `CVE-2026-149613` (high), `CVE-2026-149614` (high), `CVE-2026-151725` (high),
  `CVE-2026-149615` and `CVE-2026-149636`; `symfony/workflow` `CVE-2026-151742`.
- Requires `phil/conversation-bundle` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-15

### Security

- Refuses `easycorp/easyadmin-bundle` before 5.11.2 when it is installed: the security release of 2026-12-15 fixes the
  advisories on the versions up to 5.11.1, among them custom actions and nested forms that bypass
  `setEntityPermission()` or the `EA_ACCESS_ENTITY` voters, search, filters and sorting that read restricted fields, and
  uploaded files saved under an executable or HTML extension. The 22 advisories of 2026-12-15, all fixed in 5.11.2:
  `GHSA-6f79-wg5c-74vr` and `GHSA-cvr9-v475-4f6g` (high); `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`,
  `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`,
  `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`,
  `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` and `GHSA-xhhj-2rrf-xx5c`
  (moderate); `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` and `GHSA-84qg-g3px-fp77` (low).

## 0.2.0-alpha - 2026-12-11

### Security

- Requires `phil/conversation-bundle` 0.1.4-alpha, released beside this version, which requires Symfony UX 3.9; earlier
  versions are no longer accepted.
- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.
- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

### Added

- `Helpdesk::adopt()` takes a conversation that already exists as a request, nothing copied — the offline hand-off of
  phil/live-chat calls it —; the requester must take part in the conversation.
- Replies by email (VA22): `noteMail()` notes the `Message-ID` of each mail of a request in the new table
  `phil_helpdesk_mail`, `ofMail()` finds the request a mail replies to by `In-Reply-To`, then by the latest of its
  `References`, and `answerByMail()` adds the reply as the requester's answer once per mail. Run
  `doctrine:migrations:diff` to create the table.
- `TicketLinks` and the Twig function `phil_helpdesk_link()` (VA23): the absolute link to a request for the person a
  mail goes to, the requester's page or the agents'.

### Changed

- `Helpdesk` takes the store of the mails, `MailThreadRepository`, after the flag of `workflow.announce`; without it, no
  mail is threaded. `HelpdeskExtension` takes `TicketLinks` after the directory of the participants.
- The alias of the `main` branch is `0.2.x-dev`, the minor version these changes open, so that the packages that
  require 0.2 install beside the main branch.

## 0.1.3-alpha - 2026-12-08

### Security

- Requires `phil/conversation-bundle` 0.1.3-alpha, whose real-time documentation asks for a Mercure hub 1.1.7 or later;
  earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/notifications-bundle` 0.5, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.
- The workflow `phil_helpdesk_ticket` no longer dispatches `workflow.announce`, which asked every guard of the
  transitions enabled after each transition, the application's included, with no one listening.
  `phil_helpdesk.workflow_announce: true` dispatches it again; every other event of `symfony/workflow` is dispatched as
  before. `Helpdesk` takes the flag after the dispatcher.
- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.

### Fixed

- The desk of the agents and the list of a requester's requests read `?page=` into `PageQuery` with `#[MapQueryString]`
  and `skip_invalid_attributes`: a value that is not a whole number (`?page=abc`, `?page[]=2`) shows the first page
  instead of answering 400, a page below 1 the first, and a page above 100 000 the 100 000th, so that the offset of the
  query stays bounded.

## 0.1.1-alpha - 2026-11-25

### Changed

- The development requirements accept `phil/notifications-bundle` 0.4 and `phil/privacy-bundle` 0.3, the minor versions
  of their main branches and no earlier one, so that the package installs on its own beside those bundles.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `symfony/event-dispatcher-contracts` 3.8), and of
  each development requirement (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, …).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-f7rw-7wx5-3c54: a link to a route, like the menu links of this bundle, passed its `routeParams` to the controller
  of that route as arguments.

### Security

- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-f7rw-7wx5-3c54: an application
  cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.1.0-alpha - 2026-11-20

### Added

- Requests that are conversations of phil/conversation-bundle, opened by the requester alone, with a queue, a status
  and an assignee; an agent who answers or is assigned joins the conversation.
- The Symfony Workflow state machine `phil_helpdesk_ticket`: new, open, waiting, resolved, closed; an agent's answer
  makes the request wait for the requester, the requester's answer brings it back; take, resolve, reopen and close by
  hand; a closed request takes no more messages.
- Queues declared by configuration with the roles of their agents, checked through `QueueAccess`; the desk filtered by
  queue, status and assignee, read by pages; assigning, moving between queues.
- Canned replies: Twig templates of the application, written for the request, offered by queue, behind the port
  `CannedReplies` that an adapter to the application's content templates replaces.
- `TicketOpened` and `TicketAssigned`, by identifiers only.
- The DBAL store, the table of `HelpdeskTables` built with `Schema::editor()` and added to the schema the ORM generates,
  moments in UTC; tested on SQLite, MySQL 8.4 and PostgreSQL 17.
- The pages of the requesters and the desk of the agents, with the stateless CSRF token `phil_helpdesk`, the recipes
  `Button`, `Badge`, `Input`, `NativeSelect` and `Textarea` of the kit, and labels in English and French.
- The desk grafted on every EasyAdmin dashboard through `#[AdminRoute]`, in its layout, with `HelpdeskAdmin::menuItem()`.
- The notification of an agent a request is assigned to by someone else, through phil/notifications-bundle.
- The export and the erasure of a member's requests through the contracts of phil/privacy-bundle.
- The Flex recipe in `recipe/0.1`: the bundle registered, one queue and the routes.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
