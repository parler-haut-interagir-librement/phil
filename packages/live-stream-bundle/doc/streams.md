# Streams and their page

## Channels

A `Channel` says where a stream is watched. Every address is HTTPS.

| Channel | Built from | Link | Player |
|---|---|---|---|
| Owncast | `Channel::owncast(Url)`, the root of its web interface, which may sit under a path | the server | `/embed/video` |
| YouTube | `Channel::youTube('dQw4w9WgXcQ')`, the identifier of the live video | `watch?v=` | `youtube-nocookie.com/embed/` |
| Twitch | `Channel::twitch('login')` | the channel | `player.twitch.tv`, with the page's host as `parent` |
| HLS | `Channel::hls(Url)`, a playlist the site serves | the playlist | none: the browser's own player |

## Phases

A `LiveStream` is `Upcoming`, `Live`, `Ended`, or `Replay` once its recording is published. Its phase follows what its
channel was seen doing, never the clock: a stream that starts late stays announced until it is on the air.

```php
$stream->recordStatus(true, $now);   // StreamWentLive, the first time
$stream->recordStatus(false, $now);  // StreamEnded
$stream->publishReplay(Url::fromString('https://cdn.example.com/session-12/index.m3u8'));
```

A stream back on the air after an end resumes: it keeps its start, its end and its replay are forgotten, and
`StreamWentLive` says `resumed`. A replay is published only once the stream has ended.

## The status check

`StatusRefresher::refresh()` asks the `LiveStatus` service whether the channel is on the air, records the answer with
the clock's time, dispatches the event of the change, if any, and returns the phase. Run it from a scheduled task,
every minute around the announced start, and store the stream after it. A platform that does not answer, or answers
something unclear, changes nothing.

The bundle's `LiveStatus` is `OwncastStatus`, which reads `online` from the server's public `/api/status`, without
following redirections. It does not answer for the other platforms.

Listen to `StreamWentLive` to announce the stream to its followers, with `phil/notifications-bundle` for instance, and
to `StreamEnded` to prepare its replay.

## The facade

`FacadeHtml::render($stream, $parentHost, $wording)` writes the block of the event page for the phase:

- announced: the title and the start, in a `<time>` element, written by intl in the wording's locale and the start's
  time zone;
- on the air: the poster, a link to the platform and a hidden button; the player waits in a `<template>`, which loads
  nothing. The Stimulus controller shows the button and, when it is pressed, puts the player in the block's place.
  For an HLS playlist, the block holds only the link, for the application to play the stream with the browser's
  player, through `phil/video-bundle` for instance;
- over: a sentence that says the replay is coming;
- archived: a link to the replay.

`FacadeWording::english()` and `FacadeWording::french()` give the words; an application gives its own with the
constructor, `{title}` and `{platform}` replaced where they appear. Every text is escaped.

## The JSON-LD

`LiveStreamJsonLd::encode($stream, $pageUrl, $description)` writes the schema.org `VideoObject` of the stream, with its
`BroadcastEvent` marked `isLiveBroadcast`, its real start and end once known, the poster as `thumbnailUrl` and, once
archived, the recording as `contentUrl`. The JSON is escaped for a script element.
