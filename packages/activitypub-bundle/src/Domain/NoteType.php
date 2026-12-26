<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain;

/**
 * The texts the bundle reads and writes: a message, an article, or the page that opens a thread on Lemmy.
 */
enum NoteType: string
{
    case Note = 'Note';
    case Article = 'Article';
    case Page = 'Page';
}
