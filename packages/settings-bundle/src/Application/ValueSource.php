<?php

declare(strict_types=1);

namespace Phil\SettingsBundle\Application;

/**
 * Where the value a setting has comes from, so that a page can say, before a reset, which value will take over.
 */
enum ValueSource: string
{
    /** The value stored for the user or the site. */
    case Stored = 'stored';

    /** The value a visitor keeps in the preferences cookie. */
    case Cookie = 'cookie';

    /** The declaration's default: nothing is stored, or what is stored no longer keeps the setting's rules. */
    case Default = 'default';
}
