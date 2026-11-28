<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Integration\CommerceSubscription;

use Override;
use Phil\CommerceSubscriptionBundle\Application\FeatureAccess;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Keeps the subscriptions as a source of grants only when the application registers `FeatureAccess`, which
 * `phil/commerce-subscription-bundle` does once enabled: installed without being enabled, the bundle gives no grant.
 */
final class SubscriptionEntitlementsPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(SubscriptionEntitlements::class) && !$container->has(FeatureAccess::class)) {
            $container->removeDefinition(SubscriptionEntitlements::class);
        }
    }
}
