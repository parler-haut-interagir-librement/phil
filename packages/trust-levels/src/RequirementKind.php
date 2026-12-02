<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

/**
 * What a requirement asks: a count at least or at most a value, or an account at least that old.
 */
enum RequirementKind: string
{
    case AtLeast = 'at_least';
    case AtMost = 'at_most';
    case MemberFor = 'member_for';
}
