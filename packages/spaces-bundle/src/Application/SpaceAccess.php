<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Application;

use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Phil\SpacesBundle\Application\Contract\SpaceKindInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * What a person may do in a space, from the roles the application gives them there. A kind of space no service
 * describes gives no role, so it refuses everything.
 */
final readonly class SpaceAccess
{
    public function __construct(
        private Spaces $spaces,
        private SpaceKinds $kinds,
    ) {
    }

    /**
     * Whether the person manages the modules of the space.
     */
    public function manages(?UserInterface $user, SpaceRef $space): bool
    {
        $kind = $this->kinds->find($space->kind);

        return $kind instanceof SpaceKindInterface && [] !== array_intersect($kind->rolesOf($user, $space->id), $kind->managerRoles());
    }

    /**
     * Whether the person holds the permission of a module, such as `forum.post`: the module is active in the space and
     * one of their roles there holds the permission.
     */
    public function allows(?UserInterface $user, string $permission, SpaceRef $space): bool
    {
        $roles = $this->kinds->find($space->kind)?->rolesOf($user, $space->id) ?? [];

        return [] !== $roles && $this->spaces->view($space)->allows($roles, $permission);
    }
}
