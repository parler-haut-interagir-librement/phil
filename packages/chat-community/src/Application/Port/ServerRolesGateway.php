<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application\Port;

interface ServerRolesGateway
{
    /**
     * @return list<string> the ids of the server roles the member holds
     */
    public function rolesOf(string $memberId): array;

    /**
     * @param string $reason kept in the server's audit log, 512 characters at most
     */
    public function addRole(string $memberId, string $roleId, string $reason): void;

    public function removeRole(string $memberId, string $roleId, string $reason): void;
}
