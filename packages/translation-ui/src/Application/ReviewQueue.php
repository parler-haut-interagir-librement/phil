<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Domain\Enum\QueueFilter;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;

/**
 * The segments of every content waiting for someone in a language, one page at a time.
 *
 * A page is found by its place in the contents, not by a count of the segments already seen: approving some of them
 * does not make the next page jump over others.
 */
final readonly class ReviewQueue
{
    public const int PER_PAGE = 50;

    /** The most contents read for one page, even when it stays short. */
    public const int MAX_READ = 50;

    public function __construct(
        private SiteDocuments $documents,
        private DocumentReader $reader,
    ) {
    }

    /**
     * @param int $from the place of the first content to read
     * @param int $skip how many segments of that content are left out
     */
    public function page(LanguageTag $language, QueueFilter $filter, int $from = 0, int $skip = 0): QueuePage
    {
        $references = $this->documents->references($language);
        $from = max(0, $from);
        $end = min(\count($references), $from + self::MAX_READ);
        $views = [];

        for ($place = $from; $place < $end; ++$place) {
            $document = $this->documents->get($references[$place]);

            if (!$document instanceof SiteDocument || !$document->isTranslatedInto($language)) {
                continue;
            }

            foreach ($this->reader->read($document, $language)->views as $view) {
                if (($place === $from && $view->position < $skip) || !$filter->accepts($view)) {
                    continue;
                }

                if (\count($views) >= self::PER_PAGE) {
                    return new QueuePage($views, [$place, $view->position]);
                }

                $views[] = $view;
            }
        }

        return new QueuePage($views, $end < \count($references) ? [$end, 0] : null);
    }
}
