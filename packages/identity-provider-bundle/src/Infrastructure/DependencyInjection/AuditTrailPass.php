<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\AuditBundle\Application\AuditLog;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\IdentityProviderBundle\Application\Activity\RecentActivity;
use Phil\IdentityProviderBundle\Application\Contract\AuditRecorder;
use Phil\IdentityProviderBundle\Application\Modules;
use Phil\IdentityProviderBundle\Infrastructure\Audit\AuditBundleActivityLog;
use Phil\IdentityProviderBundle\Infrastructure\Audit\AuditBundleRecorder;
use Phil\IdentityProviderBundle\Infrastructure\Audit\NullAuditRecorder;
use Phil\IdentityProviderBundle\Infrastructure\Http\ActivityController;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Takes back what "auto" wired to phil/audit-bundle when that bundle, though registered, has no trail to write to — it
 * registers none until its `serializer` is set — or no log to read. Only a compiler pass sees the services of another
 * bundle: each extension loads in a container of its own.
 */
final readonly class AuditTrailPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $recorded = $container->hasDefinition(AuditRecorder::class) && AuditBundleRecorder::class === $container->getDefinition(AuditRecorder::class)->getClass();

        if ($recorded && !$container->has(AuditTrail::class)) {
            $container->register(AuditRecorder::class, NullAuditRecorder::class);
            $container->log($this, 'phil/audit-bundle is registered without an AuditTrail: set "phil_audit.serializer" for the events of the accounts to be recorded.');
            $recorded = false;
        }

        if (!$container->hasDefinition(AuditBundleActivityLog::class) || ($recorded && $container->has(AuditLog::class))) {
            return;
        }

        foreach ([ActivityController::class, RecentActivity::class, AuditBundleActivityLog::class] as $id) {
            $container->removeDefinition($id);
        }

        /** @var list<string> $modules */
        $modules = $container->getDefinition(Modules::class)->getArgument(0);
        $container->getDefinition(Modules::class)->replaceArgument(0, array_values(array_diff($modules, [Modules::ACTIVITY])));
    }
}
