<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\Contract\ActorResolver;
use Phil\AuditBundle\Application\Contract\AuditNotifier;
use Phil\AuditBundle\Application\Contract\ImpersonatorResolver;
use Phil\AuditBundle\Application\Contract\TenantScope;
use Phil\AuditBundle\Infrastructure\Profiler\AuditDataCollector;
use Phil\AuditBundle\Infrastructure\Security\SecurityActorResolver;
use Phil\AuditBundle\Infrastructure\Security\SecurityImpersonatorResolver;
use Phil\AuditBundle\Infrastructure\Tenancy\TenancyTenantScope;
use Phil\TenancyBundle\Application\TenantContext;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Keeps the adapters of the context only where what they read exists: the actor and the impersonator of the Security
 * component with its token storage, the tenant of `phil/tenancy-bundle` with its context. An extension cannot see the other bundles'
 * services when it loads; this pass runs once they are all registered, and removes an adapter, with its alias, that
 * would read nothing — and the profiler's collector when no profiler collects.
 */
final class ContextPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $this->keepWhen($container, 'security.token_storage', SecurityActorResolver::class, ActorResolver::class);
        $this->keepWhen($container, 'security.token_storage', SecurityImpersonatorResolver::class, ImpersonatorResolver::class);
        $this->keepWhen($container, TenantContext::class, TenancyTenantScope::class, TenantScope::class);
        $this->collectWhenProfiled($container);
    }

    /**
     * The profiler's collector stands as the trail's notifier in debug; without a profiler it would keep rows nobody
     * reads, for the life of a worker: the trail is given the application's notifier back.
     */
    private function collectWhenProfiled(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(AuditDataCollector::class) || $container->has('profiler')) {
            return;
        }

        $container->removeDefinition(AuditDataCollector::class);

        if ($container->hasDefinition(AuditTrail::class)) {
            $container->getDefinition(AuditTrail::class)->replaceArgument(4, new Reference(AuditNotifier::class, ContainerInterface::NULL_ON_INVALID_REFERENCE));
        }
    }

    private function keepWhen(ContainerBuilder $container, string $needed, string $adapter, string $port): void
    {
        if (!$container->hasDefinition($adapter) || $container->has($needed)) {
            return;
        }

        $container->removeDefinition($adapter);

        if ($container->hasAlias($port) && $adapter === (string) $container->getAlias($port)) {
            $container->removeAlias($port);
        }
    }
}
