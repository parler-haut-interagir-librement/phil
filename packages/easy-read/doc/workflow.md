# Workflow

A version goes from draft to review to validated, and gives way to the next validated version of the same content
item, level and locale. A version withdrawn or superseded is kept, never deleted.

| Status | Reached by | Next |
|---|---|---|
| `Status::Draft` | `draft()`, `revise()`, a rejection | `revise()`, `submit()`, `withdraw()` |
| `Status::InReview` | `submit()` | `review()`, `revise()`, `withdraw()` |
| `Status::Validated` | The last approval it needs | `withdraw()`; superseded by the next validated version |
| `Status::Superseded` | The next validated version of the same content item, level and locale | None |
| `Status::Withdrawn` | `withdraw()` | None |

## Drafting

```php
$version = $easyRead->draft(
    'ana',                              // the author, a member of the application
    new ContentRef('notice', '7'),      // the content item
    EasyRead::fingerprint($source),     // the state of the source it is written from
    Level::PlainLanguage,
    'fr-CA',
    new Audience('Tenants of the city', ['Legal terms', 'Long sentences']),
    $text,
);
```

The text is UTF-8 of 1 to 100 000 characters, its line ends made `\n`, without control characters other than line
ends and tabs. The fingerprint is any revision number of the application, or `EasyRead::fingerprint()` of the source
text.

`revise()` replaces the text of a draft or of a version under review, which goes back to draft: its reviews and
justifications are cleared, since they spoke of the former text. The member who revises it is kept as its reviser.

## Checking and submitting

`check()` gives the report of the version's text. `submit()` sends a draft to review once every rule that still finds
something carries a justification:

```php
$easyRead->submit($version->id, [
    'capitals' => 'The name of the program is kept as the law writes it.',
]);
```

A rule that still finds something without a justification refuses the submission with `ChecksNotPassed`, whose
`rules` lists them. Justifications of rules that find nothing are dropped; one that names no rule of the checker is
refused.

## Reviewing

```php
$easyRead->review('editor-1', $version->id, ReviewerRole::Editor, true, 'Clear and faithful to the source.');
$easyRead->review('reader-1', $version->id, ReviewerRole::Panel, false, 'I do not know the word "lease".');
```

- An **approval** counts toward validation. A plain-language version is validated by an editor's approval; an
  easy-read version by an editor's and by as many approvals in the panel role as the service asks, one by default.
- A **rejection** says what to change, and sends the version back to draft; its reviews stay for its author to read.
- A second review by the same member in the same round replaces the first.
- The **author and the reviser** of the text never review it: `NotAllowed`.
- The application says which role a person holds. The library does not decide who belongs to a panel of readers: the
  easy-to-read rules ask that they be people the text is written for.

On validation, the validated version of the same content item, level and locale is superseded, and `VersionValidated`
names both.

## A text drafted by a tool

A tool, such as a language model, may draft the text. `draft()` and `revise()` then take the reference of its
declaration, as phil/creation-disclosure keeps it; `Version::isAssisted()` tells it. The rules and the reviews are the
same: the tool helps, people validate.

## Showing the version beside its source

```php
$version = $easyRead->current($notice, Level::PlainLanguage, 'fr-CA', EasyRead::fingerprint($source));
```

`current()` gives the validated version. Given the fingerprint of the source as it stands, a version written from an
older state is not given: the source changed, and a new version is drafted. `Version::isWrittenFrom()` tells the same
of any version.

## Withdrawing

`withdraw()` closes a version that is not closed, with the member and a reason; it is kept, and `VersionWithdrawn` is
dispatched.

## A member's data

- `exportOf()` gives the versions a member wrote, revised, reviewed in their current round or withdrew.
- `forgetMember()` takes their name off the versions and the reviews; the versions stay.
- `forgetContent()` removes every version of a content item that is deleted.

The events carry identifiers only: the version, the content item's key, the level and the locale.
