# What's new

## Writing a note

A migration of `phil/migration` writes its notes with `note()`, one per change, in each locale:

```php
$this->note([
    'fr' => '* [improved] [admins] L\'export des membres est deux fois plus rapide.',
    'en' => '* [improved] [admins] The export of members is twice as fast.',
]);
```

A note is one item of a Markdown list, `* ` or `- ` then its text, maybe headed by tags:

| Tag | Meaning | Without it |
|---|---|---|
| `[new]`, `[improved]`, `[fixed]` | The category: something new, something better, something fixed | New |
| `[admins]`, `[members]` | The audience: those who administer the application, or every member | Members |

The tags come first, each once, in either order. A bracket that is not one of them begins the text, as does a second
tag of a kind already given: `* [fixed] [new] Hello.` is a fix whose text is `[new] Hello.`. The text is one line of 1
to 1 000 characters, without a control character nor one that turns the direction of the text. It may carry Markdown: a link to the documentation, to a
demonstration video of `phil/demo-videos`, to the forum where the change was discussed.

`[admins]` keeps a note out of the panel of members and out of the feed, nowhere else: a chat channel of `phil/migration`
receives every note of its locale, tags included. Write nothing confidential in a note when a channel is public.

## What is kept

Each message of a recorded transport is read line by line. A line that is not an item of a list — a title, a blank
line — is left out; each item becomes a `ReleaseNote`: its line, the locale of the transport and the moment of the
run, in UTC.

A note's identifier comes from its locale, category, audience, text and day. The same note announced twice the same
day — a replayed run, two channels of one locale — is kept once; announced again on another day, it is a new note.

## The panel

`WhatsNew::latest()` gives the latest notes of a locale for a reader, newest first, twenty by default and a hundred at
most. A member reads the notes for members; an administrator reads those and the notes for administrators. Notes of
the same run come in the order the migrations wrote them, the last first.

```php
foreach ($whatsNew->latest('fr', $isAdmin ? Audience::Admins : Audience::Members) as $note) {
    // $note->line->category, $note->line->text, $note->publishedAt
}
```

## The badge

`unread()` counts the notes of a locale for a reader announced since the member last read — all of them if they never
did. `markAllRead()` marks every note announced until now as read, once the member opens the panel.

What a member read is one moment, kept in their own settings like their other preferences. No list of the notes they
opened is kept, and nothing counts who read what: the badge is for the member, not a measure of them.

## The changelog

`Changelog::section()` writes the same notes as a section in the manner of Keep a Changelog, grouped by category in
the order given, under `### Added`, `### Changed` and `### Fixed` by default:

```php
$markdown = Changelog::section($whatsNew->latest('en', Audience::Admins, 100));
```

Other headings and another level are given as arguments, `['new' => 'Ajouté', 'improved' => 'Modifié', 'fixed' =>
'Corrigé']` and `'##'` for a French changelog; a category left out keeps its default heading.

## The feed

With `phil/feed-bundle`, `Feed\ReleaseNotesFeed` serves the notes of one locale as a feed: Atom, RSS and JSON Feed at
`/feeds/{name}.atom`, `.rss` and `.json`, the newest first, paged as the bundle pages. Register one service per locale;
autoconfiguration tags it as a feed:

```php
use Phil\FeedBundle\Domain\ValueObject\Channel;
use Phil\ReleaseNotes\Feed\ReleaseNotesFeed;
use Phil\Url\Url;

$feed = new ReleaseNotesFeed(
    $store,
    'release-notes-fr',
    'fr',
    new Channel('Quoi de neuf', Url::fromString('https://example.org/quoi-de-neuf'), language: 'fr'),
);
```

Only the notes for members are in it: a feed is public, and a note for administrators may tell what a visitor should
not read. Each entry is a note: its text as the title, Markdown left as written, its category as the category of the
entry, its moment as its date, and the page of the channel at the fragment `#note-<id>` as its address and identifier;
the "What's new" page gives each note that `id` attribute. No page of `phil/publishing` changes this feed, so it is
announced to no WebSub hub.
