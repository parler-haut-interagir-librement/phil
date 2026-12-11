<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Domain;

/**
 * Who sees an album without its share link: anyone, the signed-in members, or only those who edit it.
 */
enum Visibility: string
{
    case Public = 'public';
    case Members = 'members';
    case Private = 'private';
}
