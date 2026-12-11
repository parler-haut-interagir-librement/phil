<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application\Port;

use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnection;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnectionSchema;
use SensitiveParameter;

interface LinkedRolesGateway
{
    /**
     * Declares the criteria once, or again after they change: it replaces the previous schema whole.
     */
    public function registerSchema(RoleConnectionSchema $schema): void;

    /**
     * @param string $accessToken the member's OAuth2 token, granted with the scope that lets the site write their role connection
     */
    public function pushConnection(#[SensitiveParameter] string $accessToken, RoleConnection $connection): void;
}
