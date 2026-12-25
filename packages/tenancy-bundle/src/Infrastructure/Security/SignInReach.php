<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Security;

use Phil\TenancyBundle\Application\Contract\AccountSharing;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;

/**
 * Whether an account that signed in on one tenant is signed in on the tenant of the request too: the one rule of the
 * sessions and of the "remember me" cookies.
 *
 * It is where it signed in, on the tenants {@see AccountSharing} shares it with and, when it signed in on none, where
 * the reachable tenants decide after the firewall.
 *
 * @internal
 */
final readonly class SignInReach
{
    public function __construct(
        private TenantContext $context,
        private AccountSharing $sharing,
        private bool $reachableTenantsDecide = false,
    ) {
    }

    public function includesVisited(string $account, ?TenantId $signedInOn): bool
    {
        $visited = $this->context->current();
        $home = $signedInOn instanceof TenantId ? $visited instanceof TenantId && $visited->equals($signedInOn) : !$visited instanceof TenantId;

        return $home || (!$signedInOn instanceof TenantId && $this->reachableTenantsDecide) || $this->sharing->isShared($account, $signedInOn, $visited);
    }
}
