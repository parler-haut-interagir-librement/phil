<?php

declare(strict_types=1);

namespace Phil\CustomFields;

/**
 * Tells whether the person a page is built for holds a permission, for the restricted fields. An application adapts its
 * own security to it: a role, a voter attribute, a group membership.
 */
interface PermissionCheckerInterface
{
    public function isGranted(string $permission): bool;
}
