<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Application\Contract;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A kind of space of the application: a group, an organization, a course. The application implements one service per
 * kind; the bundle asks it which spaces exist and who holds which role there, and keeps neither.
 */
interface SpaceKindInterface
{
    /**
     * The name of the kind, as in `new SpaceRef('group', $id)`: 1 to 64 lowercase letters, digits or `_`.
     */
    public function name(): string;

    /**
     * What people call the space, or null when no space has this identifier.
     */
    public function label(string $id): ?string;

    /**
     * The address of the page of the space, for the link back from the pages of the bundle; null for no link.
     */
    public function url(string $id): ?string;

    /**
     * Every role a member may hold in a space of this kind, in the order the pages show them.
     *
     * @return array<string, string> the label, or its translation key, by role
     */
    public function roles(): array;

    /**
     * The roles that manage the modules of a space: turn them on and off, set them, order their tabs, choose who holds
     * their permissions.
     *
     * @return list<string>
     */
    public function managerRoles(): array;

    /**
     * The roles the person holds in the space: none for a stranger, and none in a space that does not exist. A visitor
     * who is not signed in is null, and may hold a role of the public.
     *
     * @return list<string>
     */
    public function rolesOf(?UserInterface $user, string $id): array;
}
