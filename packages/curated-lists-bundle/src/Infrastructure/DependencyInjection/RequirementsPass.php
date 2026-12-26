<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\TrustLevels\TrustLevels;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Stops the container from building, with what to install, when the contribution policy reads trust levels no bundle
 * registered.
 */
final readonly class RequirementsPass implements CompilerPassInterface
{
    public const string TRUST_TAG = 'phil_curated_lists.trust_policy';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ([] !== $container->findTaggedServiceIds(self::TRUST_TAG) && !$container->has(TrustLevels::class)) {
            throw new LogicException(\sprintf('The contribution policy "trust_privilege" of phil/curated-lists-bundle reads %s: install and enable phil/trust-levels-bundle, or pick another "phil_curated_lists.contribution.policy".', TrustLevels::class));
        }
    }
}
