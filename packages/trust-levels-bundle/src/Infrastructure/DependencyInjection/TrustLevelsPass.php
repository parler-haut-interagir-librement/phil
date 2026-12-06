<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\ModerationBundle\Application\Contract\TrustedHiders;
use Phil\ModerationBundle\Application\NoTrustedHiders;
use Phil\TrustLevelsBundle\Application\Contract\MemberLocksInterface;
use Phil\TrustLevelsBundle\Application\NoMemberLocks;
use Phil\TrustLevelsBundle\Infrastructure\Lock\SymfonyMemberLocks;
use Phil\TrustLevelsBundle\Infrastructure\Moderation\TrustLevelsTrustedHiders;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * What only the whole container tells: whether the lock factory exists, and whether the moderation still trusts
 * nobody to hide.
 *
 * - Without the configured lock factory, the changes of a member run without a lock.
 * - The port `TrustedHiders` of phil/moderation-bundle points at the trust levels when it points at
 *   `NoTrustedHiders`; an alias the application set to its own service stays.
 */
final readonly class TrustLevelsPass implements CompilerPassInterface
{
    public const string LOCK_FACTORY = 'phil_trust_levels.lock_factory';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $this->locks($container);
        $this->moderation($container);
    }

    private function locks(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(SymfonyMemberLocks::class) || !$container->hasParameter(self::LOCK_FACTORY)) {
            return;
        }

        $factory = $container->getParameter(self::LOCK_FACTORY);

        if (\is_string($factory) && $container->has($factory)) {
            return;
        }

        $container->removeDefinition(SymfonyMemberLocks::class);
        $container->register(NoMemberLocks::class, NoMemberLocks::class);
        $container->setAlias(MemberLocksInterface::class, NoMemberLocks::class)->setPublic(true);
    }

    private function moderation(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(TrustLevelsTrustedHiders::class) || !$container->hasAlias(TrustedHiders::class)) {
            return;
        }

        $alias = $container->getAlias(TrustedHiders::class);

        if (NoTrustedHiders::class !== (string) $alias) {
            return;
        }

        $container->setAlias(TrustedHiders::class, TrustLevelsTrustedHiders::class)->setPublic($alias->isPublic());
    }
}
