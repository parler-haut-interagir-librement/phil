# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/listings` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- The documentation says that `Listing::$location` holds the exact place, for storage: show `locationFor()`.

## 0.2.0-alpha - 2026-12-26

### Security

- An expired listing of a kind moderated before publication goes back to `pending_review` when it is edited, as a
  published one does. It stayed expired, and `extend()` then showed the new text to everyone without a moderator reading
  it. A listing edited while expired under an earlier version is still stored as `expired`: have a moderator read those
  before they are extended.
- `Responder::respond()` refuses an identifier already taken, with the new `Refusal::IdentifierTaken`. It wrote the new
  response over the old one, even another member's, two requests at the same instant included. The same response sent
  twice by its member stays `already_responded` while the first is open.

### Added

- `KindPolicy` takes `editHours`, 24 by default: how long the author may rewrite a listing once it is published, null for
  no limit. `Listing::editByAuthor()` holds them to it, `isEditableByAuthorAt()` tells the page whether to show the
  button, and `edit()` stays for the team, whatever the listing's age.
- `Listing::relaunch()`: the author publishes the listing anew for its kind's whole lifetime, and may edit it again. It
  counts as an extension.

### Changed

- **Breaking:** `ResponseStore` gains `add()`, which writes a new response unless its identifier is taken, in one step,
  and answers whether it did; `respond()` calls it instead of `save()`. Add it to your store: an `INSERT` that answers
  false when the unique key refuses it.
- Requires `phil/ddd` 0.1, the vocabulary shared by the libraries and bundles that model a domain. `InvalidListing`,
  `ResponseRefused` and `ForbiddenTransition` implement `Phil\Ddd\Exception\DomainError`: an application catches them
  with the other errors of the domain in a single `catch`. `UnknownKind`, a kind the configuration declares no policy
  for, stays as it was.

## 0.1.0-alpha - 2026-11-11

### Added

- `ListingId`, `MemberId` and `ResponseId`: identifiers the application chooses, 1 to 64 ASCII letters, digits, `.`,
  `_`, `:` or `-`, without personal data.
- `ListingKind` and `ModerationReason`: lowercase ASCII keys of at most 64 bytes.
- `Title`: valid UTF-8, white space folded, no control or format character, 1 to 120 characters, input bounded to
  2048 bytes before any pattern runs.
- `Location`: online, or an area shown to everyone with an exact place shown only to the author and to accepted
  respondents; `approximate()`.
- `Criterion` — a choice of up to 32 values, an integer range or a flag — and `Criteria`, at most 32 per listing, one
  per name; `meets()` tells whether a listing's criteria meet the criteria a search wants.
- `KindPolicy`: lifetime, reminder, extension and number of extensions in days, `Moderation` before or after
  publication, reports that hide a listing, minimum age, whether the kind takes responses and how many open ones,
  every number bounded; `KindPolicies`, the policies by kind, each kind declared once.
- `Listing` and `ListingStatus`: the life of a listing as pure transitions — `draft()`, `submit()`, `approve()`,
  `reject()`, `remove()`, `report()`, `edit()`, `extend()`, `close()`, `at()`, `markReminded()` —, `isVisibleAt()`,
  `needsReminderAt()`, `admitsAge()`, `locationFor()` and `restore()`; the minimum age is the older of the listing's
  and the kind's.
- `Response` and `ResponseStatus`: a response without message, pending, accepted, declined or withdrawn;
  `permitsContact()` only once both members consent.
- `Responder` and `Refusal`: who may respond — a visible listing of a kind that takes responses, never its author,
  no block in either direction, the minimum age, one open response per member, the kind's bound of open responses —
  and the author's acceptance, refused when the listing is no longer visible, after a block, or when the respondent
  no longer meets the minimum age.
- `BlockList`, `MemberAges` and `ResponseStore`, the ports the application implements.
- `ListingsException`, implemented by `InvalidListing`, `ForbiddenTransition`, `UnknownKind` and `ResponseRefused`.
- The benchmark of a search's meeting of criteria, the visibility of a listing, a title and a set of criteria.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
