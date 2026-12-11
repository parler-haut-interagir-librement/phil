<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application;

use Phil\ChatCommunity\Application\Port\ServerMembersGateway;
use Phil\ChatCommunity\Domain\Roles\RoleMapping;
use Phil\ChatCommunity\Domain\Server\JoinConsent;
use SensitiveParameter;

/**
 * Adds a member to the server from the site, with the roles their site roles give, once they have agreed to it.
 */
final readonly class ServerJoiner
{
    public function __construct(
        private ServerMembersGateway $gateway,
        private RoleMapping $mapping,
    ) {
    }

    /**
     * @param list<string> $siteRoles
     */
    public function join(JoinConsent $consent, #[SensitiveParameter] string $accessToken, array $siteRoles): void
    {
        $this->gateway->join($consent->memberId, $accessToken, $this->mapping->serviceRolesFor($siteRoles));
    }
}
