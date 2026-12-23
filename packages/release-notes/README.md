# phil/release-notes

**The release notes Doctrine migrations announce, kept for a "What's new" panel in the application, with an unread
badge per member and the changelog from the same notes.**

phil/release-notes builds on `phil/migration`, where each migration writes the notes of the change it brings. Its
`RecordingPublisher` is the publisher of that library's announcer: the messages of its recording transports are read
line by line and kept as notes, while those of the other transports — the chat channels — go on to the publisher it
wraps. The notes of one source thus reach both the chat and the panel.

- A note is an item of a Markdown list, maybe headed by its **category** — `[new]`, `[improved]`, `[fixed]` — and its
  **audience** — `[admins]` —: `* [fixed] [admins] The export of members keeps the accents.` A note without tags is
  new and for every member. Its text may carry Markdown, a link to the documentation or to a demonstration video. `[admins]` keeps a note from the panel and
  the feed of members only: a chat channel receives every note, so write nothing confidential in one.
- `WhatsNew` gives the **latest notes** in the reader's locale and for their audience, newest first; administrators
  read the notes of members too.
- The **unread badge** counts the notes announced since the member last read. That moment is kept in the member's own
  settings, never a list of the notes they opened: nothing tracks them note by note.
- `Changelog` writes a **section in the manner of Keep a Changelog** from the same notes, grouped by category.
- The same note announced twice the same day — a replayed run, two channels of one locale — is kept once.

It is a plain PHP library on `phil/migration` and `psr/clock`. The notes and the moments members read live behind two
interfaces, in memory for tests. The panel, its badge and its page belong to the application or to a bundle.

## Status

| Part | State |
|---|---|
| `NoteLine`: an item of a list read strictly, its category and audience, its text of up to 1 000 characters | Implemented and tested |
| `RecordingPublisher` on `phil/migration`, other transports passed on | Implemented and tested |
| `WhatsNew`: latest notes by locale and audience, unread count, marking read | Implemented and tested |
| `Changelog`: a Keep a Changelog section from the notes | Implemented and tested |
| `Feed\ReleaseNotesFeed`: the notes for members as a feed of `phil/feed-bundle` | Implemented and tested |
| In-memory store and read markers | Implemented and tested |
| A fuzz target on the note reader | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing and wiring the publisher into `phil/migration`. |
| [What's new](doc/whats-new.md) | Writing notes, what is kept, the panel, the badge, the changelog and the feed. |
| [Extension points](doc/extension-points.md) | The store and the read markers an application implements, and when they are stable. |
| [Testing](doc/testing.md) | The package's tests, and testing code that reads notes. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/release-notes
```

```php
// In a migration of phil/migration:
$this->note(['fr' => '* [fixed] Les dates passées sont refusées.', 'en' => '* [fixed] Dates in the past are refused.']);
```

```php
$publisher = new RecordingPublisher($store, ['release_notes_fr' => 'fr', 'release_notes_en' => 'en'], $clock, new ChatterPublisher($chatter));
$announcer = new Announcer([
    new Channel('release_notes_fr', 'fr', maxLength: 100_000),
    new Channel('release_notes_en', 'en', maxLength: 100_000),
    new Channel('discord_releases', 'fr', title: '# A new release is online{counter}'),
], $publisher, $logger);

$whatsNew = new WhatsNew($store, $markers, $clock);
$whatsNew->unread('member-42', 'fr', Audience::Members); // 1
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, `phil/migration` and `psr/clock`; `phil/feed-bundle` for the feed.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
