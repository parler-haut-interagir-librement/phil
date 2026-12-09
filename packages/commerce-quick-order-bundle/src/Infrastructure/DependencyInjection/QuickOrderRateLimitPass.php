<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Infrastructure\DependencyInjection;

use LogicException;
use Override;
use Phil\CommerceQuickOrderBundle\Infrastructure\RateLimit\RateLimitThrottle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Stops the build when a limiter `rate_limits` names is not one `phil/rate-limit-bundle` declares: a misspelt name
 * would otherwise fail on the buyer's first paste. Every limiter of that bundle, its own or another package's, is a
 * service tagged `phil_rate_limit.limiter` with its name.
 */
final class QuickOrderRateLimitPass implements CompilerPassInterface
{
    public const string LIMITER_TAG = 'phil_rate_limit.limiter';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(RateLimitThrottle::class)) {
            return;
        }

        $declared = [];

        foreach ($container->findTaggedServiceIds(self::LIMITER_TAG) as $tags) {
            foreach ($tags as $tag) {
                if (\is_array($tag) && \is_string($tag['name'] ?? null)) {
                    $declared[] = $tag['name'];
                }
            }
        }

        /** @var array<string, string|null> $limiters */
        $limiters = $container->getDefinition(RateLimitThrottle::class)->getArgument(2);

        foreach ($limiters as $action => $limiter) {
            if (null !== $limiter && !\in_array($limiter, $declared, true)) {
                sort($declared);

                throw new LogicException(\sprintf('phil_commerce_quick_order.rate_limits.%s names the limiter "%s", which phil/rate-limit-bundle does not declare; it declares %s.', $action, $limiter, [] === $declared ? 'none' : '"'.implode('", "', $declared).'"'));
            }
        }
    }
}
