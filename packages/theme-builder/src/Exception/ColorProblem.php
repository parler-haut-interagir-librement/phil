<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Exception;

/**
 * Why a typed colour is refused, for a message in the language of the person.
 */
enum ColorProblem: string
{
    case Unreadable = 'unreadable';
    case Translucent = 'translucent';
    case OutsideSrgb = 'outside_srgb';
}
