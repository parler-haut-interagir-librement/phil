<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Xliff;

use Phil\TranslationMemory\Fingerprint;
use Phil\TranslationMemory\SegmentState;

/**
 * One unit of an XLIFF file as the library reads and writes it: the key of its segment, its source and target as
 * inline HTML, the state of the target, a note for translators, and the exact fingerprint of the target the segment had
 * when the file was made — of the empty text when it had none —, `null` when the file does not say.
 */
final readonly class XliffUnit
{
    public function __construct(
        public string $key,
        public string $source,
        public ?string $target = null,
        public SegmentState $state = SegmentState::Untranslated,
        public ?string $note = null,
        public ?Fingerprint $targetFingerprint = null,
    ) {
    }
}
