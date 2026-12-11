<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application\Port;

use Phil\ChatCommunity\Domain\Moderation\Sanction;
use Phil\ChatCommunity\Domain\Server\ServerWidget;
use SensitiveParameter;

interface ServerMembersGateway
{
    /**
     * @param string       $accessToken the member's OAuth2 token, granted with the scope that lets the site add them
     * @param list<string> $roleIds     the server roles they hold on arrival
     */
    public function join(string $memberId, #[SensitiveParameter] string $accessToken, array $roleIds): void;

    /**
     * Every sanction the service reports on the member, expired ones included.
     *
     * @return list<Sanction>
     */
    public function sanctionsOf(string $memberId): array;

    public function widget(): ServerWidget;
}
