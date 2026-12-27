<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Symfony\Component\Translation\MessageCatalogue;

/**
 * The catalogue to write for a domain in a language.
 */
final readonly class ExportedMessages
{
    /**
     * @param int $changed how many messages differ from the files of today
     * @param int $waiting how many messages have no translation to publish, and keep what the files say
     */
    public function __construct(
        public MessageCatalogue $catalogue,
        public int $changed,
        public int $waiting,
    ) {
    }
}
