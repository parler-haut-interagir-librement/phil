# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/transcription` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.6-alpha.

### Security

- [A whisper.cpp server](doc/installation.md#a-whispercpp-server) asks for whisper.cpp 1.9.4 or later: 1.9.3, a
  pre-release, fixed a read past the end of the buffer on a very short recording and a write past it on a malformed
  model file.

## 0.1.5-alpha - 2026-12-26

### Security

- Requires `phil/timed-text` 0.1.4-alpha, its latest security release, at least; earlier versions are no longer
  accepted.

## 0.1.4-alpha - 2026-12-16

### Security

- Requires `symfony/mime` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/mime` `CVE-2026-149604` (high),
  `CVE-2026-149605` (high), `CVE-2026-149606` (high), `CVE-2026-149607` and `CVE-2026-149608`.

## 0.1.3-alpha - 2026-12-08

### Changed

- `WhisperCppTranscriber` and `OpenAiTranscriber` write their `multipart/form-data` requests with `symfony/mime`, now
  required, in place of their own encoder: each field now carries `Content-Type: text/plain; charset=utf-8` and every
  part `Content-Transfer-Encoding: 8bit`, which form parsers ignore, and the boundary is the one Symfony Mime
  draws. The recording is still read in chunks as the request is sent, never whole in memory, under the same reduced
  name. `ext-sodium` is no longer required.

## 0.1.2-alpha - 2026-12-01

### Security

- Requires `phil/timed-text` 0.1.2-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`symfony/http-client-contracts` 3.8).

## 0.1.0-alpha - 2026-11-15

### Added

- The model: `Transcript` of `Segment`s in a declared `Language` — `fr-CA` included —, with its engine and its
  `ReviewState`; `toTrack()` and `fromTrack()` for an editor, `publish()` in each format of phil/timed-text once
  reviewed, `NotReviewed` before.
- The port `Contract\Transcriber`, its `Processing` — local or cloud —, and `TranscriptionRequest` with the
  `RecordingConsent` of the people heard; `Transcription`, which asks the consent before any transcriber sees the
  request and leaves every transcript to review.
- `WhisperCpp\WhisperCppTranscriber`: a whisper.cpp server run by the site, `verbose_json`.
- `OpenAi\OpenAiTranscriber` and `Deepgram\DeepgramTranscriber`: cloud services refused without consent before the file
  is opened, keys as sensitive parameters, endpoints set by the operator.
- `Reader\VerboseJsonReader` and `Reader\DeepgramReader`: the responses read within `TranscriptionLimits`, a segment
  that cannot be timed or is blank skipped, speakers named after a pattern.
- The recording streamed in chunks, the response read within its bytes, a failure that never quotes the body.
- The exceptions, all `Exception\TranscriptionException`: `ConsentRequired`, `InvalidTranscription`,
  `TranscriptionFailed`, `LimitExceeded`, `NotReviewed`.
- The fuzz targets `verbose-json` and `deepgram`.
- The package skeleton, its documentation in `doc/`, `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
