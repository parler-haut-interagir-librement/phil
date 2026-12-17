<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

use Phil\ContentTemplates\Exception\InvalidFill;

/**
 * What one filled UJO document has written so far, counted as it is written: nested repetitions multiply blocks long
 * before the JSON exists.
 *
 * @internal
 */
final class UjoBudget
{
    private int $blocks = 0;

    private int $bytes = 0;

    /**
     * @throws InvalidFill past the blocks of a document
     */
    public function block(): void
    {
        if (++$this->blocks > TemplateRenderer::MAX_BLOCKS) {
            throw InvalidFill::because('the filled document would hold more than 10 000 blocks');
        }
    }

    /**
     * @throws InvalidFill past the bytes of a document
     */
    public function text(string $text): string
    {
        $this->bytes += \strlen($text);

        if ($this->bytes > TemplateRenderer::MAX_OUTPUT_BYTES) {
            throw InvalidFill::because('the filled text would be longer than 1 MiB');
        }

        return $text;
    }
}
