<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Domain\ValueObject;

use Phil\TranslationMemory\Check\Checked;
use Phil\TranslationMemory\Check\Flags;
use Phil\TranslationMemory\Check\SameAsSource;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationUi\Domain\Enum\Standing;

/**
 * A segment of a content in a language, as a person has to judge it: where it stands, and which language the public
 * really reads in its place.
 */
final readonly class SegmentView
{
    public Standing $standing;

    /**
     * @param LanguageTag $servedIn   the language of the text the public reads
     * @param string      $servedText the text the public reads
     */
    public function __construct(
        public SiteDocument $document,
        public LanguageTag $language,
        public Segment $segment,
        public int $position,
        public LanguageTag $servedIn,
        public string $servedText,
        public Flags $flags = new Flags(),
        public bool $isMachine = false,
    ) {
        $this->standing = $this->judged();
    }

    /**
     * Whether the public reads another language than the one it asked for, which the page itself never says.
     */
    public function isFallback(): bool
    {
        return !$this->servedIn->equals($this->language);
    }

    /**
     * What the person was looking at, sent back with the form: a decision made on another text is refused.
     */
    public function shown(): string
    {
        return hash('sha256', implode("\0", [$this->segment->state->value, $this->segment->source, $this->segment->target ?? '']));
    }

    public function anchor(): string
    {
        return 'segment-'.hash('xxh3', $this->document->reference."\0".$this->segment->key);
    }

    private function judged(): Standing
    {
        return match ($this->segment->state) {
            SegmentState::Untranslated => Standing::Missing,
            SegmentState::Suggested => Standing::Suggested,
            SegmentState::Stale => Standing::Stale,
            // A reviewer who approved the same text did it on purpose.
            SegmentState::Reviewed => $this->isSameText() ? Standing::Kept : Standing::Reviewed,
            SegmentState::Translated => match (true) {
                !$this->isSameText() => Standing::Translated,
                $this->flags->dismisses(SameAsSource::NAME) => Standing::Kept,
                default => Standing::Copied,
            },
        };
    }

    /**
     * Whether the target repeats the words of its source. From `fr` to `fr-CA`, it says nothing: most texts do.
     */
    private function isSameText(): bool
    {
        $checked = Checked::segment($this->segment, $this->document->source->language, $this->language);

        return $checked instanceof Checked && !$this->document->isWrittenIn($this->language) && [] !== new SameAsSource()->check($checked);
    }
}
