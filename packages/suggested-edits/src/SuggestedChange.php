<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits;

use Phil\TextDiff\ChangeKind;

/**
 * One change of a suggestion, read against the current content: what it removes and what it puts in its place, and,
 * when it still applies, where in the current text — in characters for a screen, in bytes for `substr()`.
 *
 * A change no longer applies, and its offsets are null, when the content changed since the author saw it at the same
 * place: a token both changed, or an insertion next to the other change.
 */
final readonly class SuggestedChange
{
    public function __construct(
        public int $index,
        public ChangeKind $kind,
        public string $old,
        public string $new,
        public bool $applicable,
        public ?int $start = null,
        public ?int $end = null,
        public ?int $byteStart = null,
        public ?int $byteEnd = null,
    ) {
    }
}
