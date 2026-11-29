# Installation

```sh
composer require phil/reading-progress
```

The package needs PHP 8.5 or later with the `mbstring` extension, and nothing else.

## A first document

The application describes the text as blocks in reading order, from its own content, each time it needs it: the
identifier the page gives each block, and the text the reader reads of it. A heading, a paragraph, a list or a quotation
gives its text; a figure gives its caption, or nothing.

```php
use Phil\ReadingProgress\Block;
use Phil\ReadingProgress\Document;

$blocks = [];

foreach ($chapter->blocks() as $block) {
    $blocks[] = new Block($block->id, $block->plainText());
}

$document = new Document($chapter->id, $blocks);
```

A content of UJO (Universal JSON Output) already gives each block an identifier; any other content does so by giving
each block an `id` attribute on the page, the same one each time the page is shown.

## A first reader

The application stores one progress per reader and document, in a text column of up to 1,024 bytes, and starts from
`Progress::none()`.

```php
use Phil\ReadingProgress\Progress;

$stored = $row?->progress ?? Progress::none()->toString();

$update = Progress::fromString($stored)->record(
    $document,
    $readerId,
    $document->positionAt($blockId, $offset),
    $clock->now(),
);

$row->progress = $update->progress->toString();
```

[Progress](progress.md) explains the events and resuming; [Documents and positions](positions.md) explains what the
page reports.
