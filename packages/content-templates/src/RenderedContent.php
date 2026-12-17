<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

/**
 * What using a template gives: a copy of its text, filled, which keeps no link to the template — changing the template
 * afterwards never changes it. The identifier and the locale of the body say where it came from, for a journal.
 */
final readonly class RenderedContent
{
    public function __construct(
        public string $text,
        public string $templateId,
        public string $locale,
        public Format $format,
    ) {
    }
}
