<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain;

/**
 * Which logo a file is: for a light background, for a dark one, in one colour, or the square icon.
 */
enum LogoVariant: string
{
    case Light = 'light';
    case Dark = 'dark';
    case Monochrome = 'monochrome';
    case Icon = 'icon';
}
