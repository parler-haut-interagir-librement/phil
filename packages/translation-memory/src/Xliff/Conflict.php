<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Xliff;

use Phil\TranslationMemory\Fingerprint;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\SegmentState;

/**
 * A unit of an imported file whose segment has another target than the one the file was made from: the segment as it
 * is, which the merge kept, and the target and state the file brings.
 */
final readonly class Conflict
{
    public function __construct(
        public Segment $segment,
        public string $target,
        public SegmentState $state,
    ) {
    }

    /**
     * The unit that takes the file's target over the segment shown here: merged, it is applied while the segment still
     * has that target, and is a conflict again once it changed.
     */
    public function unit(): XliffUnit
    {
        return new XliffUnit($this->segment->key, $this->segment->source, $this->target, $this->state, targetFingerprint: Fingerprint::exact($this->segment->target ?? ''));
    }
}
