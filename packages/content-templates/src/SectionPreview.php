<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

/**
 * What replacing a section would touch, to show before it is done: the heading kept, its level, the headings under it
 * that the replacement removes with their text, and the heading where the section stops — null at the end of the
 * document.
 */
final readonly class SectionPreview
{
    /**
     * @param list<string> $subheadings
     */
    public function __construct(
        public string $heading,
        public int $level,
        public array $subheadings,
        public ?string $next,
    ) {
    }
}
