<?php

declare(strict_types=1);

namespace Phil\EasyRead;

/**
 * Whom a review speaks for. An editor checks the text against the source and the rules; a panel member is one of the
 * readers the version is written for, who says whether it is understood. The application says which role a person
 * holds: the library does not decide who belongs to a panel.
 */
enum ReviewerRole: string
{
    case Editor = 'editor';
    case Panel = 'panel';
}
