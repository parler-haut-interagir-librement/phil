<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Domain\ValueObject;

use Phil\TranslationUi\Domain\Enum\PublicationState;
use Phil\TranslationUi\Domain\Enum\Standing;

/**
 * What the public reads of one content in a language, counted by segments.
 */
final readonly class PublicationLine
{
    public function __construct(
        public SiteDocument $document,
        public PublicationState $state,
        public int $total = 0,
        public int $own = 0,
        public int $inherited = 0,
        public int $missing = 0,
        public int $copied = 0,
    ) {
    }

    public static function notPlanned(SiteDocument $document): self
    {
        return new self($document, PublicationState::NotPlanned);
    }

    public static function of(DocumentReading $reading): self
    {
        $total = $reading->total();
        $missing = $reading->foreign();
        $state = match (true) {
            0 === $missing => 0 === $reading->inherited() ? PublicationState::Complete : PublicationState::Inherited,
            $missing === $total => PublicationState::None,
            default => PublicationState::Partial,
        };

        return new self($reading->document, $state, $total, $reading->own(), $reading->inherited(), $missing, $reading->count(Standing::Copied));
    }

    /**
     * Whether a person may want to look: the content is not wholly written in the language, or repeats its source.
     */
    public function isNoted(): bool
    {
        return PublicationState::Complete !== $this->state || $this->copied > 0;
    }
}
