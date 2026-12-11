<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\Announcement;

use InvalidArgumentException;

/**
 * Who an announcement may notify. Text is never parsed for mentions: a quoted "@everyone" stays text, and only the
 * roles and members named here, or everyone when asked for explicitly, are notified.
 */
final readonly class AllowedMentions
{
    /**
     * @param list<non-empty-string> $roles
     * @param list<non-empty-string> $users
     */
    private function __construct(
        public bool $everyone,
        public array $roles,
        public array $users,
    ) {
    }

    public static function none(): self
    {
        return new self(false, [], []);
    }

    /**
     * Notifies the whole server: an organiser's explicit choice, never a default.
     */
    public static function everyone(): self
    {
        return new self(true, [], []);
    }

    /**
     * @param list<string> $roles the service's ids of the roles notified
     * @param list<string> $users the service's ids of the members notified
     */
    public static function only(array $roles = [], array $users = []): self
    {
        return new self(false, self::ids($roles), self::ids($users));
    }

    /**
     * @param list<string> $ids
     *
     * @return list<non-empty-string>
     */
    private static function ids(array $ids): array
    {
        foreach ($ids as $id) {
            if ('' === $id) {
                throw new InvalidArgumentException('A mentioned role or member needs an id.');
            }
        }

        /** @var list<non-empty-string> */
        return array_values(array_unique($ids));
    }
}
