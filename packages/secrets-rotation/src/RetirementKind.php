<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

/**
 * When a previous key leaves its ring.
 */
enum RetirementKind: string
{
    case Immediately = 'immediately';
    case After = 'after';
    case AfterRewrap = 'after-rewrap';
    case Forever = 'forever';
}
