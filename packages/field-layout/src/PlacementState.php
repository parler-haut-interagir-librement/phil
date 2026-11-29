<?php

declare(strict_types=1);

namespace Phil\FieldLayout;

/**
 * What a placement is for one submission, once its conditions are evaluated on the server.
 */
enum PlacementState: string
{
    /** Shown and editable: its submitted value is validated and written. */
    case Editable = 'editable';

    /** Shown, not editable: its stored value is shown, whatever was submitted. */
    case ReadOnly = 'read_only';

    /** Not shown: neither validated nor written, unless it is always saved. */
    case Hidden = 'hidden';
}
