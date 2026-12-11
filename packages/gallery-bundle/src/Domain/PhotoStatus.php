<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Domain;

/**
 * A contribution waiting for its approval, a photo shown to whoever sees its album, or one hidden from them and kept
 * for the editors.
 */
enum PhotoStatus: string
{
    case Pending = 'pending';
    case Published = 'published';
    case Hidden = 'hidden';
}
