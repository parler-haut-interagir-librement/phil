<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application;

use Phil\ChatCommunity\Application\Port\ServerRolesGateway;
use Phil\ChatCommunity\Domain\Roles\RoleChanges;
use Phil\ChatCommunity\Domain\Roles\RoleMapping;
use Psr\Log\LoggerInterface;

/**
 * Gives a member the server roles their site roles map to, and takes back the managed ones they no longer earn.
 * Every change is logged with its member, role and reason, so that it can be traced and undone.
 */
final readonly class RoleSynchronizer
{
    public function __construct(
        private RoleMapping $mapping,
        private ServerRolesGateway $gateway,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<string> $siteRoles
     */
    public function synchronize(string $memberId, array $siteRoles, string $reason = 'Roles synchronized from the site'): RoleChanges
    {
        $changes = $this->mapping->changes($siteRoles, $this->gateway->rolesOf($memberId));
        $this->apply($memberId, $changes, $reason);

        return $changes;
    }

    /**
     * Applies changes already computed, such as the reverse of a synchronization to undo it.
     */
    public function apply(string $memberId, RoleChanges $changes, string $reason): void
    {
        foreach ($changes->added as $roleId) {
            $this->gateway->addRole($memberId, $roleId, $reason);
            $this->logger->info('Chat role added', ['member_id' => $memberId, 'role_id' => $roleId, 'reason' => $reason]);
        }

        foreach ($changes->removed as $roleId) {
            $this->gateway->removeRole($memberId, $roleId, $reason);
            $this->logger->info('Chat role removed', ['member_id' => $memberId, 'role_id' => $roleId, 'reason' => $reason]);
        }
    }
}
