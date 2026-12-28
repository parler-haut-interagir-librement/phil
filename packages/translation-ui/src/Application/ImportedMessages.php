<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

/**
 * What an import of the catalogue files did.
 */
final readonly class ImportedMessages
{
    /**
     * @param int          $imported  the messages whose translation was read
     * @param list<string> $differing the identifiers of the messages already translated otherwise on the pages, left alone
     * @param int          $skipped   the messages cut into several sentences, whose file cannot be split the same way
     */
    public function __construct(
        public int $imported,
        public array $differing = [],
        public int $skipped = 0,
    ) {
    }
}
