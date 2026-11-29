# Progress

A `Progress` is one reader's progress through one document:

| Property or method | Gives |
|---|---|
| `position` | The last position recorded, or null before the first one |
| `furthestPercent` | The furthest percent reached, from 0 to 100; it never goes down |
| `updatedAt` | The instant of the last position, or null |
| `completedAt` | The instant the reading was complete, or null |
| `isStarted()` | Whether a position was recorded |
| `isCompleted()` | Whether the reading is complete |

It keeps no history of reading, minute by minute or block by block: a page that needs to measure time spent per
section measures an audience, with its own consent.

## Recording a position

```php
$update = $progress->record($document, $readerId, $position, $clock->now(), completionPercent: 95);
```

`record()` changes nothing in place and returns a `ProgressUpdate`: the `progress` to store and the `events` to
dispatch.

- The position becomes the last position, and the furthest percent becomes the higher of the stored one and the
  position's.
- The first position gives a `ReadingStarted` event.
- The first time the furthest percent reaches the completion percent, the reading is complete and gives a
  `ReadingCompleted` event. The completion percent is from 1 to 100 and defaults to 100; a lower one suits a page whose
  last blocks a reader seldom scrolls to, such as references or credits.
- A position that starts and completes the reading at once gives both events, the start first.

The events carry the document identifier, the reader identifier and the instant, nothing more: a listener reads the
rest from the application's storage. A course step, a reading quest, a badge or a certificate listens to them.

`record()` throws `InvalidProgress` for a reader identifier or a completion percent outside its bounds, and
`InvalidPosition` for a block the document does not hold.

## Two devices

A reader may read on a phone and a computer, and a device may send its position late, once it is back online. A
position recorded at an instant older than the last one, in whole seconds, still counts for the furthest percent and
for completion, but does not replace the last position nor its instant. A position of the same second does.

## Resuming

`Progress::resume($document)` finds the last position again in the document as it is now, as
`Document::locate()` does, and gives a lost location before the first position. A "Continue where you left off" link
is shown only when the location is not lost, and only to a reader who is signed in: the progress belongs to the
reader, never to a shared device.

## Storing

`toString()` gives the text to store, of at most 1,024 bytes (`Progress::MAX_STORED_LENGTH`):

```json
{"block":"steps","offset":12,"quote":"then add two percent of salt.","percent":64,"updated":1800000000,"completed":null}
```

The instants are Unix times in whole seconds. `Progress::fromString()` reads it back and throws `InvalidProgress` when
the text is too long, is not this object with its keys in this order, or holds a value outside its bounds or values
that do not hold together; when the text was not JSON, the `JsonException` is the previous one. A damaged text is
never read as a reading not started, which would give the start event again.

A reader who asks to forget their progress, or whose account is erased, has their stored text deleted with their other
data: the text names no person, but it sits beside the reader's identifier.
