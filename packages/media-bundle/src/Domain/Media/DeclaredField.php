<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Domain\Media;

/**
 * What people declared of a medium, and that a new file may make false.
 */
enum DeclaredField: string
{
    case Title = 'title';
    case Alt = 'alt';
    case Credit = 'credit';
    case License = 'license';

    /** The AI disclosure, or the digital source type it follows from. */
    case AiDisclosure = 'ai_disclosure';
}
