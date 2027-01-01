# Profiles

A member has one profile. `Profiles` changes it; `ProfilePages` reads it for a viewer. The application checks that the
member acting is the profile's member, or a moderator: the bundle never reads the security of the request.

## Audiences

The page and each of its parts — the pronouns, the bio, the links, each field — have an audience:

| Audience | Who sees it |
|---|---|
| `public` | Everyone, visitors who are not signed in included. |
| `members` | The signed-in members. |
| `only_me` | The member alone. |

A part is shown when both the page and the part admit the viewer. The page of a new profile is `members` unless
`create()` is given another audience; its parts start at `only_me`, and the member opens those they want. A change
without an audience keeps the one the part has.

A viewer is a `Viewer`, built by the application from its own security:

```php
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;

Viewer::visitor();            // not signed in
Viewer::member('member-42');  // a signed-in member
Viewer::moderator('mod-3');   // a member who moderates
```

A moderator opens every page, an `only_me` page included, and reads the parts set to `public` or `members`; a part set
to `only_me` stays the member's alone. The member always sees their whole profile, and `ProfileView::$own` tells the
page it is theirs.

## The parts

```php
$profiles->create('member-17', 'Ana Lopes', Audience::Public);
$profiles->rename('member-17', 'Ana L.');
$profiles->changeAudience('member-17', Audience::Members);   // hidden from visitors
$profiles->changePronouns('member-17', 'she/her', Audience::Public);
$profiles->changeBio('member-17', "Teacher.\nBoard games on Fridays.", Audience::Members);
$profiles->changeLinks('member-17', ['https://blog.example/', 'https://social.example/@ana'], Audience::Public);
```

| Part | Rule |
|---|---|
| Display name | 1 to 80 characters on one line; always shown with the page. |
| Pronouns | 1 to 40 characters on one line, in a part of their own; null or blank removes them. |
| Bio | Plain text of 1 to 5,000 bytes, line breaks kept; null or blank removes it. The application renders it as text. |
| Links | Up to ten web addresses read by `phil/url`, kept canonical, without duplicates, in the member's order. A link kept keeps its verification. |

A profile already there is refused by `create()` with `ProfileExists`; a change to a member without a profile throws
`ProfileNotFound`. A value that breaks a rule throws `InvalidProfile`.

## The fields

The application declares the fields under `fields`; a member gives each a value and an audience:

```php
$profiles->changeField('member-17', 'city', 'Laval');                    // the field's default audience
$profiles->changeField('member-17', 'city', 'Laval', Audience::Public);  // an audience of its own
$profiles->changeField('member-17', 'city', null);                       // erased
```

Without an audience, a value keeps the one it has, or takes the definition's default. Null or blank erases the value and
keeps the audience chosen: a value given later is not shown to more people. An erased field is not shown, and
`export()` gives it with an empty value. A field the application does not declare is refused. A value whose field is no
longer declared stays in its table but is no longer shown.

| Type | Value |
|---|---|
| `line` | Text on one line, up to `max_length` characters. |
| `text` | Text of several lines, up to `max_length` bytes. |
| `url` | A web address, `http` or `https`, on a public host, read by `phil/url` and kept canonical, 255 characters at most. |
| `choice` | One of the `choices`, compared exactly. |

## The page

```php
$view = $pages->view('member-17', Viewer::member('member-42'));
```

`view()` returns a `ProfileView` — the name, the pronouns and bio when shown, the links shown with the moment each was
verified, the fields shown in the order the application declares them — or null when there is nothing for the
viewer: no profile, a page whose audience does not admit them, or an owner who keeps it from them. The last case reads
exactly as the first: a viewer never learns that they are blocked.

## The directory

A member's page appears in the directory once they turn it on:

```php
$profiles->list('member-17', true);

$entries = $pages->directory(Viewer::member('member-42'), ['city' => 'laval', 'level' => 'expert'], limit: 20, offset: 0);
```

The directory holds the listed profiles whose page admits the viewer, sorted by name without case then by member. Each
`DirectoryEntry` gives the member, the name and the pronouns when they are shown to the viewer.

- A filter names a field declared `filterable` — a line or a choice — and its value is checked by the field, then
  compared whole and without case. A profile matches only when that value's audience admits the viewer: a filter never
  reveals a value the viewer could not read. The two ways Unicode writes an accented letter are the same value.
- Five filters at most, and 1 to 100 rows per page.
- A profile its owner keeps from the viewer is left out of the page, which may then hold fewer rows than asked.

## Structured data

`personJsonLd()` gives the schema.org `Person` of a page a visitor opens, for a JSON-LD script of its page: the name,
the address given, the bio when public, and as `sameAs` the public links found to link back. It returns null for a page
a visitor does not open.

```php
$person = $pages->personJsonLd('member-17', Url::fromString('https://example.org/members/member-17'));
```

## The history of names

Each rename keeps the name left, with its moment, up to `name_history` names per member, the oldest forgotten first. A
moderator reads them, the latest first:

```php
$changes = $pages->nameHistory('member-17', Viewer::moderator('mod-3'), limit: 20);
```

Anyone else is refused with `ActionNotAllowed`. A rename to the same name keeps nothing.

## Export

```php
$data = $profiles->export('member-17');
```

`export()` gives everything the member wrote, whatever its audience: `profile` (null without one), `fields`, those the
application no longer declares included, and `previous_names`, the names they left.

## Erasure

```php
$profiles->erase('member-17');
```

`erase()` removes the profile, its fields and its history of names, then dispatches `ProfileErased`. A member without
a profile is erased without an error or an event.
The three are removed in one transaction: an erasure that fails leaves the profile whole. The event is dispatched once
it is committed: when a listener fails, the erasure stands and the event is not sent again. Fields and names that an
erasure cut short before 0.5 left without a profile are removed by the next one.

With phil/privacy-bundle installed, `ProfilesPrivacy` exports and erases the member in their access and erasure requests,
as the module `profiles`, with nothing to configure.
