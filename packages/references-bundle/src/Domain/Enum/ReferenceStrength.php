<?php

declare(strict_types=1);

namespace Phil\ReferencesBundle\Domain\Enum;

/**
 * What a reference asks of its target: a strong one needs it, and refuses its deletion; a weak one lets it go, and is
 * then listed among the broken links.
 */
enum ReferenceStrength: string
{
    case Strong = 'strong';
    case Weak = 'weak';
}
