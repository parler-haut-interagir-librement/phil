<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Syntax;

/**
 * A parsed UJO body: its blocks, and the version of the editor that wrote it. The save time is left out: what a
 * template gives is new content.
 *
 * @internal
 */
final readonly class UjoDocument implements Node
{
    /**
     * @param list<UjoBlock> $blocks
     */
    public function __construct(
        public array $blocks,
        public ?string $version,
    ) {
    }
}
