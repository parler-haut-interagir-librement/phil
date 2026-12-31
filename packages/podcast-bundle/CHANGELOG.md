# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/podcast-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

**When upgrading**: run the migration that `doctrine:migrations:diff` writes before the new code, which reads three new
columns; every row is kept. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Added

- Rich notes: `EpisodeDetails` takes `richNotes`, the notes of an episode in HTML, made safe by
  `symfony/html-sanitizer`, now required. The public feed and the private ones carry them in `content:encoded`, and the
  page of the episode shows them. Without them, the feed is as before.
- The import keeps the `content:encoded` of an episode, which it lost: its links, its lists and its images.
- `Downloads::carryOver()` takes over the downloads the former host counted. Given again for the same day, a number
  replaces the one before.
- `EpisodeTexts::saveTranscript()` takes `captions`, for a transcript that also writes the sounds: the feed then says
  `rel="captions"`, and the import keeps it.

### Changed

- **Breaking**, for a store of your own: `EpisodeRepository` has a new method, `captionsByLanguage()`, and `DownloadLog`
  has `carryOver()`.
- **Breaking**: the `language` of a `RemoteText` is what the feed writes, valid or not; it was null when it was not
  valid.
- A language tag may have extensions and a private part: `fr-CA-x-local`.

### Fixed

- On the page of an episode, a line of the transcript that names no voice is no longer given to who spoke before.
- The import no longer keeps a transcript whose language it cannot read as one in the language of the podcast, where it
  took the place of another; the command names it, with the reason `language`.
- The import tries every file of a transcript in the same format, not the first one only, before it takes a format that
  keeps less.

## 0.1.1-alpha - 2026-12-29

### Fixed

- The pages have no inline `<style>` any more, which a strict content security policy refused: their width, their margins
  and the break of a long address come from `public/podcast.css`, which `assets:install` publishes.

## 0.1.0-alpha - 2026-12-26

### Added

- `Podcasts` and `Episodes`: podcasts with a `guid` that never changes, their episodes, drafts, and publication at a
  date to come.
- `Episodes::proposedNumber()`: the next number of the season, proposed at the first publication and changed by the
  author.
- `PodcastImport` and `phil:podcast:import`: a podcast imported from its feed on another host, with the `guid`, the
  date, the season and the number of each episode, its audio, its transcripts and its chapters.
- `Podcasts::moveTo()`: a permanent redirection of the public feed to another host; an imported podcast carries
  `itunes:new-feed-url`.
- `EpisodeAudio`: an MP3 or M4A file kept on the site, its type read from its content, or the address of one elsewhere.
- `PodcastFeed`: RSS 2.0 with the iTunes tags and those of Podcasting 2.0 — `guid`, `locked`, `funding`, `person`,
  `transcript`, `chapters` —, without the e-mail address of an owner.
- `EpisodeTexts`: transcripts and chapters read by `phil/timed-text`, offered as WebVTT, SRT and JSON.
- `EpisodeGate`: an episode for the subscribers is hidden from everyone else, with its chapters, its transcripts and its
  audio.
- `PrivateFeeds`: a feed per subscriber, by a token of `phil/access-links` kept as a keyed hash and revoked alone.
- `Downloads`: a listener counts once per episode and day, by a digest of `phil/ip-anonymizer` whose salt is forgotten
  when the day ends; `phil:podcast:purge` deletes the digests.
- `PodcastPrivacy`: the private feeds in the export and the erasure of `phil/privacy-bundle`.
- `FeedCheck` and `phil:podcast:check`: what the public feed lacks before it goes to the directories.
- The pages of a podcast and of an episode, without JavaScript, in English and French, and their routes in
  `config/routes.php`; drawn with the recipes Badge, Button, Card, Collapsible and Pagination of `phil/ux-kit-bundle`,
  in its layout.
- A Flex recipe, with the routes and the configuration.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
