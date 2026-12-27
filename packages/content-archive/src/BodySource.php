<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

/**
 * Which copy of a content the reader believes.
 */
enum BodySource: string
{
    /** The fields and the UJO document. An archive with any altered file is refused. */
    case Document = 'document';

    /**
     * The Markdown file of an item where someone edited it, the UJO document elsewhere. The altered Markdown files are
     * expected; any other altered file is refused.
     */
    case EditedMarkdown = 'edited-markdown';
}
