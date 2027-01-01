# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/speakers-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- Requires `phil/profiles-bundle` 0.5, its latest security release, whose new profiles hide their biography, pronouns
  and links until the member opens them: `copyFromAccount()` copies only what the member made public.

## 0.1.0-alpha - 2026-12-29

### Added

- `Speakers`: speakers with or without an account, one profile for every event, found again by their address or their
  account; `copyFromAccount()` through the `MemberProfiles` port, which reads the public profile of
  `phil/profiles-bundle` by default.
- `SpeakerEvents`: events, the speakers invited to each, a biography for one event, and when each speaker is available;
  `remove()` removes an event with everything it holds. Two requests that save the same event at the same instant: one is
  refused with a sentence that asks to start again, and nothing is lost.
- `Talks`: titles, speakers in order, time, room, publication, and a note only the speakers of a room read.
- `AvailabilityPlanner`: the times every speaker of a talk is available, and the talks at a time that does not suit
  one of them.
- `SpeakerLinks`: a personal link per speaker and event on `phil/access-links`, sent by mail or given to the organiser.
- `SpeakerSpace` and its page: a speaker changes their profile, their availability, their talks and their slides,
  reads the feedback and the names of the attendees, and writes to them.
- A page where a speaker has a link that still opens sent again, and which answers the same whether the address is a
  speaker's or not.
- `rate_limit`: the limits of the feedback form and of the link requests, with `symfony/rate-limiter`, always on: 20
  forms per person in 10 minutes, 30 links per network in an hour, 3 per address in a day. Past them, the page answers
  `429 Too Many Requests` with `Retry-After`.
- The Flex recipe `recipe/0.1`: the bundle registered, configured for one server, its routes under `/speakers`, its two
  keys in `.env`, and what is left to do said at the installation.
- `TalkSlides`: slides by address or by file — PDF, PowerPoint or OpenDocument, read from their content, without
  macros —, for the speakers or for everyone, kept through the `SlideStorage` port.
- `Feedbacks`: one rating and comment per attendee, anonymous unless signed.
- `AttendeeMessages`: a message to the attendees through Messenger, one mail each, so many per talk at most. A message
  counts once a mail may have left, and a mail that fails holds no other back.
- `SpeakerPages`: the public page of a speaker with their talks at every event, and the speakers of a programme.
- `SpeakersPrivacy`: export and erasure with `phil/privacy-bundle`.
- Pages that work without JavaScript, in English and French, drawn with the recipes of `phil/ux-kit-bundle`, and their
  routes in `config/routes.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
