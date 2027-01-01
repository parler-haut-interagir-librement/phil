# Protecting pages

## Gestures and subjects

`Gesture` names what a protection guards: `Edit`, `Move`, `Delete` and `Create`. A page has at most one protection per
gesture; protecting it again changes that protection. The subject is the application's page identifier, between 1 and
255 bytes without a control character. A title kept from creation has the subject `Subject::title('main-page')`, that
is `title:main-page`, and the gesture `Create`.

## Levels

A `Level` is a name — a lowercase identifier of at most 64 characters — and a rule of `phil/rules`. `Level::of()` builds
the rule on the condition types of `phil/content-access` (`access.member`, `access.role`, `access.feature`,
`access.institution`) added to the built-in comparisons, or to a registry the application gives:

| Protection | Rule |
|---|---|
| Semi-protection | `new Leaf('access.feature', ['feature' => 'trust:2'])`, a trust level held as a feature |
| Full protection | `new Leaf('access.role', ['roles' => ['admin']])` |
| Kept for supporters | `new Leaf('access.feature', ['feature' => 'membership'])` |

`Levels` holds from 1 to 32 levels, from the least strict to the strictest: their order alone ranks them. A level that
left the catalogue ranks above every other.

## Deciding

```php
$decision = $decider->decide('page:42', Gesture::Edit, Viewer::member('member-2'), ['team' => 'editors']);
```

The rules read the viewer, their grants and the instant, as `phil/content-access` names them, and the application's own
facts given last. The grants are read only when a rule asks for them, and once per decision.

Every protection that holds at the clock's instant is passed, the strictest first, and each level is evaluated once.
`ProtectionDecision::$allowed` says whether the person may act; `$protection` is the protection that stops them, or the
strictest when they pass, so that the page can say "protected, but you may edit"; `$explanation` holds the decisive
leaves of the failed rule. A page without protection gives `allowed` and no protection.

A protection at a level that left the catalogue refuses everyone, with an empty explanation.

## Protecting, changing, lifting

```php
$protections->protect('page:42', Gesture::Edit, 'autoconfirmed', 'Edit war', $actor, new DateTimeImmutable('+7 days'), cascade: true);
$protections->lift('page:42', Gesture::Edit, 'Calm again', $actor);
```

The reason is trimmed and holds between 1 and 500 characters. The end, when given, is after now. Only a protection of
editing cascades.

Nobody keeps others from what they cannot do themselves. Protecting asks the signed-in member to pass:

- the level of the people who protect: the strictest of the catalogue, or the level named as the last argument of
  `Protections`;
- the level set;
- the level of the protection in place, when there is one, or the strictest level when that one left the catalogue.

Lifting asks the first and the last. A refusal throws `ProtectionRefused`, whose `$level` names the level not passed,
before anything changes.

## The cascade

A protection of editing set with `cascade: true` reaches the pages its page includes. To decide on a page, the decider
asks `InclusionsInterface` which pages include it, then which include those, up to 8 levels and 256 pages in all, each
page once even in a loop; then it reads the protections of the page and of all these pages in one call to
`ProtectionStoreInterface::ofSubjects()`. Of the including pages, only the protections set to cascade count. Moving,
deleting and creating never follow the inclusions.

## The journal and the events

Each change writes a `JournalEntry`: `Protected`, `Changed`, `Lifted` or `Expired`, with the instant, the reason, the
member, the level, the end and the cascade. `Protections::journalOf()` reads the lines of a subject, the oldest first.

When a PSR-14 dispatcher is given, `PageProtected`, `ProtectionLifted` and `ProtectionExpired` carry identifiers only;
the reason stays in the journal.

## The purge and the erasure

`purgeExpired()` removes up to 500 ended protections, 1 000 at the most, the oldest ends first, each with its `Expired`
line; run it from a scheduler until it returns 0. An ended protection no longer holds even before the purge.

`forgetMember('member-1', 'erased-1')` gives what a person set and did to a replacement identifier, in the store and the
journal: the protections stay.

The reasons stay as they were written, in the protections and in the journal: a name written in a reason outlives the
erasure of the member. Ask the people who protect not to name anyone there; an application that must erase such a name
does it in its own store and journal.
