# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Read your own content | Build `Block` values from its blocks, with the identifiers the page gives them, and a `Document` from them |
| Report where the reader is | Send the block in view and its offset from the page, and build the position with `Document::positionAt()` |
| Store the progress | Store `Progress::toString()` beside the reader and the document, and read it with `fromString()` |
| Count a start or a completion | Dispatch each event of `ProgressUpdate::$events` to your listeners |
| Mark a page read before its very end | Pass a completion percent below 100 to `record()` |
| Offer to continue | Show a link to the position of `Progress::resume()` when its location is not lost |
| Show the time left | Call `Document::minutesLeft()` with the reader's own speed |
| Show a progress bar | Copy the CSS recipe of [Progress bar](progress-bar.md) |
| Word the percent, the time left and the anchoring | Translate them in the application |

## What is stable

- The values of `Anchoring`, fit for database columns and translation keys.
- The stored text of `Progress`:
  `{"block":"<id>"|null,"offset":<int>,"quote":"<text>","percent":<0-100>,"updated":<unix time>|null,"completed":<unix time>|null}`.
- The weights of the percent read: the characters of each block plus one.
- The rules of recording: the furthest percent never goes down, completion is given once, a late position does not
  replace a newer one.

## Exceptions

Every exception implements `Exception\ReadingProgressExceptionInterface`:

- `Exception\InvalidDocument`: an identifier, a block, a text, a size or a reading speed outside its bounds;
- `Exception\InvalidPosition`: a block identifier, an offset or a quote outside its bounds, or a block the document
  does not hold;
- `Exception\InvalidProgress`: a reader identifier or a completion percent outside its bounds, or stored progress that
  does not read back; when the text was not JSON, the `JsonException` is the previous one, and when it held a position
  outside its bounds, the `InvalidPosition` is.
