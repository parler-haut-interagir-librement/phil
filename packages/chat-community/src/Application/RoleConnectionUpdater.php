<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application;

use Phil\ChatCommunity\Application\Port\LinkedRolesGateway;
use Phil\ChatCommunity\Application\Port\MemberMetadata;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnectionSchema;
use SensitiveParameter;

/**
 * Keeps the service's linked roles fed with what the site knows of its members.
 */
final readonly class RoleConnectionUpdater
{
    /**
     * @param string|null $platformName the site's name, shown on the member's profile
     */
    public function __construct(
        private RoleConnectionSchema $schema,
        private MemberMetadata $metadata,
        private LinkedRolesGateway $gateway,
        private ?string $platformName = null,
    ) {
    }

    public function registerSchema(): void
    {
        $this->gateway->registerSchema($this->schema);
    }

    /**
     * Called when a member links their account, and again whenever one of their values changes.
     */
    public function update(string $memberId, #[SensitiveParameter] string $accessToken, ?string $platformUsername = null): void
    {
        $this->gateway->pushConnection(
            $accessToken,
            $this->schema->connection($this->metadata->valuesFor($memberId), $this->platformName, $platformUsername),
        );
    }
}
