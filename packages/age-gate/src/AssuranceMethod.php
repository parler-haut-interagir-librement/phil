<?php

declare(strict_types=1);

namespace Phil\AgeGate;

/**
 * How an age signal was obtained, after the methods of ISO/IEC 27566-1. The library performs only the declaration: it
 * accepts the result of the others from a platform or a proof, and never reads a face nor an identity document.
 */
enum AssuranceMethod: string
{
    case SelfDeclaration = 'self-declaration';
    case Inference = 'inference';
    case Estimation = 'estimation';
    case Verification = 'verification';

    public function isStrongerThan(self $other): bool
    {
        // The cases are declared from the weakest to the strongest.
        return array_search($this, self::cases(), true) > array_search($other, self::cases(), true);
    }
}
