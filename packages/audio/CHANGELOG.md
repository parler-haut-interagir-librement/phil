# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/audio` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Requires `phil/timed-text` 0.1.4-alpha, its latest security release, at least; earlier versions are no longer
  accepted.

## 0.2.1-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.2.0-alpha - 2026-12-16

`FfmpegAudio::transcode()` replaces the file at its target by a new one, readable by
its owner only, before ffmpeg starts.

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- No longer requires `ext-sodium`: the temporary files are named by `tempnam()`.

### Security

- `FfmpegAudio::transcode()` puts a new empty file at the target, readable and writable by its owner only (mode 0600)
  whatever the umask, before ffmpeg starts; ffmpeg writes into it as it is. A file already at the target is replaced and
  a symbolic link there is no longer followed. Before, ffmpeg created the file with the mode of the umask, often readable
  by every local account, which could read a private recording while it was encoded in a shared temporary directory. A
  target that cannot be created is an `AudioToolFailed` before ffmpeg runs, and an empty rendition is deleted.
- `FfmpegAudio::peaks()` writes the decoded samples of a waveform to a file `tempnam()` creates with mode 0600 in the
  temporary directory, before ffmpeg starts. Before, they were written to a file of the umask's mode.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/timed-text` 0.1.2-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-15

### Added

- The model of a track: `Audio` with its title, its `AudioSource`s, its duration, its waveform, its chapters as a
  `ChapterList` and its `AudioTranscript`s as `Track`s of phil/timed-text.
- The creator's listening policy: `ListeningPolicy` and `ListeningMode` — the whole track, an `Excerpt`, or nothing
  before a purchase —, and `Audio::playable()`, the files a listener's player may fetch.
- `AudioFormat` (MP3, AAC, Opus, FLAC, WAV) and `Rendition`, refusing a bitrate, channels or a sample rate no encoder
  takes.
- The ports `Contract\Transcoder`, `Contract\MetadataReader` and `Contract\PeaksGenerator`, and their adapters:
  `Ffmpeg\FfmpegAudio`, on ffmpeg and ffprobe run as external programs, and `NullAudio`.
- The bounds of each run of ffmpeg, `Ffmpeg\FfmpegLimits`: input bytes, duration, output bytes, printed output and
  time; the `file` protocol only, no standard input, renditions without the tags of the source.
- `Contract\CommandRunner` and `Ffmpeg\ProcessCommandRunner`: a program run from the list of its arguments through
  Symfony Process, stopped at its timeout or past its output.
- `Ffmpeg\FfprobeReader` and `AudioMetadata`: the report of ffprobe, bounded, with its tags.
- The waveform: `Peaks` and its JSON, the shape audiowaveform writes; `PeaksReader`, bounded; `PeaksComputer`, from raw
  samples read in chunks; `Peaks::amplitudes()`, the bars of a player.
- The exceptions, all `Exception\AudioException`: `InvalidAudio`, `LimitExceeded`, `AudioToolFailed`,
  `AudioToolUnavailable`.
- The fuzz targets `peaks` and `ffprobe`, and the benchmark of the waveform.
- The package skeleton, its documentation in `doc/`, `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
