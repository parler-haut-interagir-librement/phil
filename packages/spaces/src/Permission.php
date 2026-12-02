<?php

declare(strict_types=1);

namespace Phil\Spaces;

use Phil\Spaces\Exception\InvalidModule;

/**
 * A permission a module declares — `forum.post`, `courses.grade` — and the roles of a space that hold it until the
 * space chooses others.
 */
final readonly class Permission
{
    public const int MAX_ROLES = 32;

    public string $module;

    /** @var list<string> */
    public array $defaultRoles;

    /**
     * @param list<string> $defaultRoles the roles of the space, such as `member` or `organizer`
     */
    public function __construct(
        public string $name,
        array $defaultRoles = [],
    ) {
        $this->module = Identifier::definitionPermission($name);

        if (\count($defaultRoles) > self::MAX_ROLES) {
            throw InvalidModule::because(\sprintf('The permission "%s" names more than %d roles.', $name, self::MAX_ROLES));
        }

        $roles = [];

        foreach ($defaultRoles as $role) {
            $roles[Identifier::definitionName($role, 'role')] = true;
        }

        $this->defaultRoles = array_keys($roles);
    }
}
