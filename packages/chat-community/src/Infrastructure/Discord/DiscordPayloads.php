<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Infrastructure\Discord;

use DateTimeImmutable;
use JsonException;
use Phil\ChatCommunity\Application\Exception\UnexpectedResponse;
use Phil\ChatCommunity\Domain\Moderation\Sanction;
use Phil\ChatCommunity\Domain\Moderation\SanctionKind;
use Phil\ChatCommunity\Domain\Server\ServerWidget;

/**
 * Reads the bodies the Discord API answers, strictly: anything else is refused with UnexpectedResponse.
 */
final class DiscordPayloads
{
    /**
     * @return list<string>
     */
    public static function memberRoles(string $body): array
    {
        $roles = self::object($body)['roles'] ?? null;

        if (!\is_array($roles) || !array_is_list($roles)) {
            throw new UnexpectedResponse('A member comes with the list of their roles.');
        }

        foreach ($roles as $role) {
            if (!\is_string($role) || !Snowflake::isValid($role)) {
                throw new UnexpectedResponse('A role of the member is not a Discord id.');
            }
        }

        return $roles;
    }

    /**
     * The member's timeout, as Discord reports it: its end may already have passed.
     *
     * @return list<Sanction>
     */
    public static function sanctions(string $body, string $memberId): array
    {
        $until = self::object($body)['communication_disabled_until'] ?? null;

        if (null === $until) {
            return [];
        }

        if (!\is_string($until) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/D', $until)) {
            throw new UnexpectedResponse('The end of a timeout is not an ISO 8601 date.');
        }

        $endsAt = date_create_immutable($until);

        // An impossible day, such as February 30, parses with a warning into the next month: refused instead.
        if (false === $endsAt || false !== DateTimeImmutable::getLastErrors()) {
            throw new UnexpectedResponse('The end of a timeout is not a real date.');
        }

        return [new Sanction($memberId, SanctionKind::Timeout, $endsAt)];
    }

    public static function widget(string $body): ServerWidget
    {
        $widget = self::object($body);
        $name = $widget['name'] ?? null;
        $presenceCount = $widget['presence_count'] ?? null;
        $invite = $widget['instant_invite'] ?? null;

        if (!\is_string($name) || !\is_int($presenceCount) || $presenceCount < 0) {
            throw new UnexpectedResponse('A server widget has a name and a count of members present.');
        }

        // The invitation becomes a link on the site: only a secure web address is taken.
        if (null !== $invite && (!\is_string($invite) || !str_starts_with($invite, 'https://'))) {
            throw new UnexpectedResponse('The invitation of a server widget is not an https address.');
        }

        return new ServerWidget($name, $presenceCount, $invite);
    }

    public static function id(string $body): string
    {
        $id = self::object($body)['id'] ?? null;

        if (!\is_string($id) || !Snowflake::isValid($id)) {
            throw new UnexpectedResponse('A created object comes with its Discord id.');
        }

        return $id;
    }

    public static function userCount(string $body): int
    {
        $count = self::object($body)['user_count'] ?? null;

        if (!\is_int($count) || $count < 0) {
            throw new UnexpectedResponse('A scheduled event asked with its count comes with it.');
        }

        return $count;
    }

    /**
     * @return array<mixed>
     */
    private static function object(string $body): array
    {
        try {
            $decoded = json_decode($body, true, 32, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new UnexpectedResponse('Discord answered with a body that is not JSON.', previous: $jsonException);
        }

        if (!\is_array($decoded)) {
            throw new UnexpectedResponse('Discord answered with a body that is not an object.');
        }

        return $decoded;
    }
}
