<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application\Contract;

use Phil\TranslationUi\Domain\ValueObject\SiteDocument;

/**
 * The contents of the application to translate. Several providers may stand side by side, one per kind of content.
 */
interface DocumentProvider
{
    public const string TAG = 'phil_translation_ui.documents';

    /**
     * The references of the contents, always in the same order. They are all read to number the pages of the lists: give them
     * from one light query, without the contents.
     *
     * @return iterable<string>
     */
    public function references(): iterable;

    /**
     * The content of a reference, `null` when this provider does not have it.
     */
    public function find(string $reference): ?SiteDocument;
}
