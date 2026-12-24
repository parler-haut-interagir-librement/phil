# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/live-stream-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Security

- Requires `phil/timed-text` 0.1.4-alpha, its latest security release, at least; earlier versions are no longer
  accepted.

## 0.1.0-alpha - 2026-12-18

### Added

- `LiveStream`: a stream announced for a time, then on the air, over, and archived once its replay is published; its
  phase follows what its channel was seen doing, never the clock, and a stream back on the air resumes.
- `StreamWentLive` and `StreamEnded`, the events of each change.
- `Channel`: Owncast, YouTube, Twitch or an HLS playlist, HTTPS only, with the link to the platform, the player to
  embed — YouTube from its domain that writes no cookies, Twitch with the page's host — and Owncast's status address.
- `LiveStatus`, the port that asks a platform whether a channel is on the air; `OwncastStatus`, its adapter for
  Owncast; `StatusRefresher`, which records the answer and dispatches the event.
- `FacadeHtml` and `FacadeWording`: the block of each phase on the event page, in English, in French or in the
  application's words; on the air, the third-party player waits in an inert template until the viewer asks.
- The Stimulus controller `facade`, which shows the button and puts the player in place.
- `LiveStreamJsonLd`: the schema.org `VideoObject` of a live broadcast, escaped for its script element.
- `MediaPlaylistReader` and `Recording`: the timeline of an HLS recording, its gaps (`EXT-X-GAP`) as interruptions, the
  place to resume from, the place of a wall-clock instant and its media fragment.
- `CaptionSegmenter`: the WebVTT segments of an HLS subtitle rendition, a line across a boundary repeated in each
  segment it shows in, and the rendition's media playlist.
- `QuestionBoard`, `Question`, `SimilarPair` and `SimilarQuestions`: the questions of the stage, similar ones proposed
  in pairs as written, answered together or kept apart by the moderator.
- `LiveStreamException`, `InvalidLiveStream`, `InvalidPlaylist`, which names the line, and `InvalidQuestion`.
- The configuration keys `similarity_threshold` and `owncast_timeout`.
- The fuzz target `live-stream-playlist`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_live_stream.yaml` with its two
  options.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.
