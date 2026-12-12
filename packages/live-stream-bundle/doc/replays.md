# Replays and captions

## The timeline of a recording

`MediaPlaylistReader::read()` reads an HLS media playlist into a `Recording`: each segment's place and length from its
`EXTINF`, the segments declared missing by `EXT-X-GAP`, the instant of the start from the first
`EXT-X-PROGRAM-DATE-TIME`, and whether the playlist is closed by `EXT-X-ENDLIST`. A multivariant playlist is refused:
read one of its media playlists. A playlist is 4 MiB and 100,000 segments at most, each a day at most; each refusal
is an `InvalidPlaylist` that names the line.

```php
$recording = $reader->read($playlist);

$recording->gaps();            // [Gap(750000, 762000)]: two missing segments of 6 s from 12 min 30 s, as one
$recording->resumeFrom(750000); // 762000, the first recorded moment after the interruption
```

Show the gaps to whoever publishes the replay, and offer to resume at the first moment recorded.

## A link to a moment

A missing part keeps its length in the timeline, so that a moment of the stream stays at the same place in the
replay. `Recording::offsetAt($instant)` places a wall-clock instant, the moment a question was asked for instance, in
a dated recording; `Recording::timeFragment()` writes the media fragment that opens the replay there:

```php
$offset = $recording->offsetAt($question->askedAt);              // 780000, 13 minutes in
$link = $replayUrl.'#'.Recording::timeFragment($offset);         // …#t=780
```

`offsetAt()` returns null for an undated recording, or an instant outside it.

## The subtitle rendition

`CaptionSegmenter::segments($track, $segmentDuration, $total)` cuts a caption track of `phil/timed-text` into the
WebVTT files of an HLS subtitle rendition, each with its `X-TIMESTAMP-MAP`. A cue that runs across a boundary is
repeated in every segment it shows in, so that a viewer who joins mid-stream reads the line being spoken, even when a
long silence follows it; players drop the repeats, which carry the same timing and text.

`CaptionSegmenter::playlist($total, $segmentDuration, 'subs/{n}.vtt', $ended)` writes the media playlist of the
rendition: an `EVENT` playlist while the stream is on the air, a closed `VOD` one after.
