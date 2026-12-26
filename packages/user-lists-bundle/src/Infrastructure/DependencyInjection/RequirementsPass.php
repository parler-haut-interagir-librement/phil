<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\UserListsBundle\Application\AllMembershipRules;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Stops the container from building, with what to install, when a membership rule asks a service no bundle registered:
 * a rule that cannot be read would otherwise let anyone onto every list. The rule of the default configuration, which the
 * application never named, leaves instead.
 */
final readonly class RequirementsPass implements CompilerPassInterface
{
    public const string RULE_TAG = 'phil_user_lists.membership_rule';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        foreach ($container->findTaggedServiceIds(self::RULE_TAG) as $id => $tags) {
            foreach ($tags as $tag) {
                /** @var array{rule: string, service: string, package: string, optional: bool} $tag */
                if ($container->has($tag['service'])) {
                    continue;
                }

                if (!$tag['optional']) {
                    throw new LogicException(\sprintf('The membership rule "%s" of phil/user-lists-bundle reads %s: install and enable %s, or take the rule out of "phil_user_lists.membership.rules".', $tag['rule'], $tag['service'], $tag['package']));
                }

                $this->leave($container, $id);
            }
        }
    }

    private function leave(ContainerBuilder $container, string $policy): void
    {
        $rules = $container->getDefinition(AllMembershipRules::class);
        $rules->setArguments(array_values(array_filter($rules->getArguments(), static fn (mixed $rule): bool => !$rule instanceof Reference || $policy !== (string) $rule)));

        $container->removeDefinition($policy);
    }
}
