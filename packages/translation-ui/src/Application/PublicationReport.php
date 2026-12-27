<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Domain\ValueObject\PublicationLine;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;

/**
 * The contents the public cannot read wholly in a language, to look at before publishing. It counts; it never says
 * whether a law is respected.
 */
final readonly class PublicationReport
{
    /** The contents read for one page. */
    public const int PER_PAGE = 50;

    public function __construct(
        private SiteDocuments $documents,
        private DocumentReader $reader,
    ) {
    }

    /**
     * What the public reads of a content in a language; `null` for a content written in that language. The
     * application may ask it before it publishes one content.
     */
    public function line(SiteDocument $document, LanguageTag $language): ?PublicationLine
    {
        return match (true) {
            $document->isWrittenIn($language) => null,
            !$document->isTranslatedInto($language) => PublicationLine::notPlanned($document),
            default => PublicationLine::of($this->reader->read($document, $language)),
        };
    }

    /**
     * @param bool $onlyWaiting whether the contents the public already reads are left out
     */
    public function page(LanguageTag $language, bool $onlyWaiting = false, int $from = 0): PublicationPage
    {
        $references = $this->documents->references($language);
        $from = ListPlace::of($from, \count($references), self::PER_PAGE);
        $lines = [];
        $read = 0;

        foreach (\array_slice($references, $from, self::PER_PAGE) as $reference) {
            $document = $this->documents->get($reference);

            if (!$document instanceof SiteDocument || ($onlyWaiting && $document->isPublished)) {
                continue;
            }

            ++$read;
            $line = $this->line($document, $language);

            if ($line instanceof PublicationLine && $line->isNoted()) {
                $lines[] = $line;
            }
        }

        return new PublicationPage($lines, $read, $from, $from + self::PER_PAGE < \count($references) ? $from + self::PER_PAGE : null);
    }
}
