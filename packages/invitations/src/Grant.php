<?php

declare(strict_types=1);

namespace Phil\Invitations;

use JsonException;
use Phil\Invitations\Exception\InvalidInvitation;

/**
 * What accepting gives, for the application to apply: a role, and groups to join. The library carries it from the
 * invitation to the acceptance and applies nothing itself.
 */
final readonly class Grant
{
    public const int MAX_GROUPS = 16;

    /**
     * @var list<string>
     */
    public array $groups;

    /**
     * @param list<string> $groups
     */
    public function __construct(
        public ?string $role = null,
        array $groups = [],
    ) {
        if (null !== $role && 1 !== preg_match('/^[a-z][a-z0-9_.-]{0,63}$/D', $role)) {
            throw InvalidInvitation::because('A role is 1 to 64 lowercase letters, digits, "_", "." or "-", starting with a letter.');
        }

        if (\count($groups) > self::MAX_GROUPS) {
            throw InvalidInvitation::because(\sprintf('An invitation joins %d groups at the most.', self::MAX_GROUPS));
        }

        $seen = [];

        foreach ($groups as $group) {
            if (isset($seen[Identifier::scope($group)])) {
                throw InvalidInvitation::because('A group is named once in a grant.');
            }

            $seen[$group] = true;
        }

        $this->groups = $groups;
    }

    /**
     * The grant in the JSON a store keeps: `{"role":…,"groups":[…]}`.
     */
    public function toJson(): string
    {
        return json_encode(['role' => $this->role, 'groups' => $this->groups], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 3, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidInvitation::because('A stored grant is not JSON.');
        }

        if (!\is_array($data) || !\array_key_exists('role', $data) || !\array_key_exists('groups', $data) || 2 !== \count($data)
            || (null !== $data['role'] && !\is_string($data['role'])) || !\is_array($data['groups']) || !array_is_list($data['groups'])) {
            throw InvalidInvitation::because('A stored grant is {"role": string or null, "groups": [string, …]}.');
        }

        $groups = [];

        foreach ($data['groups'] as $group) {
            $groups[] = \is_string($group) ? $group : throw InvalidInvitation::because('A group of a stored grant is a string.');
        }

        return new self($data['role'], $groups);
    }
}
