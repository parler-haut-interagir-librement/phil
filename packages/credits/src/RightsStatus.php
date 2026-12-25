<?php

declare(strict_types=1);

namespace Phil\Credits;

enum RightsStatus: string
{
    /** Nobody has checked yet: the credit is published, and the editors find what remains to ask. */
    case ToConfirm = 'to-confirm';

    case Reserved = 'reserved';

    case Licensed = 'licensed';

    /** Used with the permission of the holder, which gives none to the reader. */
    case Permission = 'permission';

    case PublicDomain = 'public-domain';
}
