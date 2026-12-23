# Installation

```sh
composer require phil/release-notes
```

The package needs PHP 8.5 or later with `ext-mbstring`, and installs `phil/migration` and `psr/clock`.

## Wiring the publisher

`phil/migration` announces each run through one `Publisher`. `RecordingPublisher` takes its place and wraps the
publisher the application had, `ChatterPublisher` most of the time:

```php
use Phil\Migration\Announcer;
use Phil\Migration\Channel;
use Phil\Migration\ChatterPublisher;
use Phil\ReleaseNotes\RecordingPublisher;
use Symfony\Component\Clock\NativeClock;

$publisher = new RecordingPublisher(
    $store,                                                  // an implementation of Contract\ReleaseNotesStore
    ['release_notes_fr' => 'fr', 'release_notes_en' => 'en'], // the transports recorded, and the locale of each
    new NativeClock(),
    new ChatterPublisher($chatter),                          // optional: where the other transports go
);

$announcer = new Announcer([
    new Channel('release_notes_fr', 'fr', maxLength: 100_000),
    new Channel('release_notes_en', 'en', maxLength: 100_000),
    new Channel('discord_releases', 'fr', title: '# A new release is online{counter}'),
], $publisher, $logger);
```

- **The recorded transports** are channels of `phil/migration` like the others, which no chat sends: `Content::Notes`,
  no title, and a message long enough that no note is cut. Each names the locale of its notes.
- **The store** keeps the notes. `InMemoryReleaseNotesStore` serves tests; an application keeps them in its database
  by implementing `Contract\ReleaseNotesStore`, as [Extension points](extension-points.md) describes.
- **The clock** gives the moment a release is announced.
- **The next publisher** receives the messages of every other transport, whole: the notes for administrators and their
  tags too. On a public chat, write nothing confidential in a note. Without it, a message on another transport is
  refused, and the announcer logs it.

A note the publisher refuses — an empty item, a control character, more than 1 000 characters — is not kept; the others
of the message are. The message then fails with one exception that names each note refused: the announcer of
`phil/migration` logs it and goes on with the other channels, and the migrations, which already ran, are not undone.

## Building the panel's service

`WhatsNew` takes the store, the read markers and the clock:

```php
use Phil\ReleaseNotes\WhatsNew;

$whatsNew = new WhatsNew($store, $markers, new NativeClock());
```

**The read markers** keep when each member last read the notes, in their settings: an application implements
`Contract\ReadMarkers` on its own preferences; `InMemoryReadMarkers` serves tests.

Both services hold no state between calls: one instance serves every request of a worker.
