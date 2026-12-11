<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Domain;

/**
 * Who may add photos to an album, each held until it is approved: no one but its editors, any member who sees it, or
 * the participants of the event it shows.
 */
enum ContributionPolicy: string
{
    case Closed = 'closed';
    case Members = 'members';
    case Participants = 'participants';
}
