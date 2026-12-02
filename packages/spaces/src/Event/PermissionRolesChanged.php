<?php

declare(strict_types=1);

namespace Phil\Spaces\Event;

/**
 * Dispatched after a space chose the roles that hold a permission, or gave it back its default roles.
 */
final readonly class PermissionRolesChanged
{
    public function __construct(
        public string $spaceKind,
        public string $spaceId,
        public string $permission,
    ) {
    }
}
