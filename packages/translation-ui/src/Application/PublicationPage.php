<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Phil\TranslationUi\Domain\ValueObject\PublicationLine;

/**
 * One page of the publication report, and the content the next one starts at.
 */
final readonly class PublicationPage
{
    /**
     * @param list<PublicationLine> $lines the contents worth a look
     * @param int                   $read  how many contents were read for this page
     * @param int                   $from  the place of the first content read
     */
    public function __construct(
        public array $lines,
        public int $read,
        public int $from,
        public ?int $next = null,
    ) {
    }
}
