<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Support;

use Phil\ChatCommunity\Application\Port\LinkedRolesGateway;
use Phil\ChatCommunity\Application\Port\ScheduledEventsGateway;
use Phil\ChatCommunity\Application\Port\ServerMembersGateway;
use Phil\ChatCommunity\Application\Port\ServerRolesGateway;
use Phil\ChatCommunity\Domain\Events\CommunityEvent;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnection;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnectionSchema;
use Phil\ChatCommunity\Domain\Moderation\Sanction;
use Phil\ChatCommunity\Domain\Server\ServerWidget;

/**
 * Every port of a chat service, recording what it is asked.
 */
final class FakeChatService implements LinkedRolesGateway, ServerRolesGateway, ScheduledEventsGateway, ServerMembersGateway
{
    /** @var list<array<mixed>> */
    public array $calls = [];

    /** @var list<string> */
    public array $heldRoles = [];

    /** @var list<Sanction> */
    public array $sanctions = [];

    public int $interested = 0;

    public function registerSchema(RoleConnectionSchema $schema): void
    {
        $this->calls[] = ['registerSchema', $schema];
    }

    public function pushConnection(string $accessToken, RoleConnection $connection): void
    {
        $this->calls[] = ['pushConnection', $accessToken, $connection];
    }

    public function rolesOf(string $memberId): array
    {
        $this->calls[] = ['rolesOf', $memberId];

        return $this->heldRoles;
    }

    public function addRole(string $memberId, string $roleId, string $reason): void
    {
        $this->calls[] = ['addRole', $memberId, $roleId, $reason];
    }

    public function removeRole(string $memberId, string $roleId, string $reason): void
    {
        $this->calls[] = ['removeRole', $memberId, $roleId, $reason];
    }

    public function create(CommunityEvent $event): string
    {
        $this->calls[] = ['create', $event->siteId];

        return 'remote-'.$event->siteId;
    }

    public function update(string $remoteId, CommunityEvent $event): void
    {
        $this->calls[] = ['update', $remoteId, $event->siteId];
    }

    public function cancel(string $remoteId, string $reason): void
    {
        $this->calls[] = ['cancel', $remoteId, $reason];
    }

    public function interestedCount(string $remoteId): int
    {
        $this->calls[] = ['interestedCount', $remoteId];

        return $this->interested;
    }

    public function join(string $memberId, string $accessToken, array $roleIds): void
    {
        $this->calls[] = ['join', $memberId, $accessToken, $roleIds];
    }

    public function sanctionsOf(string $memberId): array
    {
        $this->calls[] = ['sanctionsOf', $memberId];

        return $this->sanctions;
    }

    public function widget(): ServerWidget
    {
        return new ServerWidget('Server', 0, null);
    }
}
