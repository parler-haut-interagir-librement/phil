<?php

declare(strict_types=1);

namespace Phil\Credits;

use Phil\Credits\Exception\InvalidCredits;

/**
 * One line of the credits: a contributor, their roles in order, and what the credit covers, such as « chapters 1 to 3 ».
 * A person thanked, or a backer, has no role.
 */
final readonly class Credit
{
    public const int ROLES = 20;

    /**
     * @param list<Role> $roles
     */
    private function __construct(
        public Contributor $contributor,
        public array $roles,
        public ?LocalizedText $note,
    ) {
    }

    /**
     * @param list<Role|Relator> $roles
     *
     * @throws InvalidCredits when a role comes twice, or there are over 20
     */
    public static function of(Contributor $contributor, array $roles = [], ?LocalizedText $note = null): self
    {
        if (\count($roles) > self::ROLES) {
            throw InvalidCredits::because(\sprintf('a credit has over %d roles', self::ROLES));
        }

        $checked = [];

        foreach ($roles as $role) {
            $role = $role instanceof Relator ? Role::of($role) : $role;

            if (array_any($checked, $role->equals(...))) {
                throw InvalidCredits::because('a credit has the same role twice');
            }

            $checked[] = $role;
        }

        return new self($contributor, $checked, $note);
    }
}
