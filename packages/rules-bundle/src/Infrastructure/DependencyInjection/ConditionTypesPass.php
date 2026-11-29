<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Infrastructure\DependencyInjection;

use InvalidArgumentException;
use Override;
use Phil\Rules\Type\ConditionTypes;
use Phil\RulesBundle\Application\RuleScopes;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Builds the registry of each declared scope from the services tagged `phil_rules.condition_type`: a tag with a
 * `scope` puts the type in that scope, a tag without one in every scope. A tag naming an undeclared scope stops the
 * compilation, as does a type name two services give in one scope (through `ConditionTypes`, when the registry is
 * built).
 */
final readonly class ConditionTypesPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(RuleScopes::class)) {
            return;
        }

        /** @var list<string> $scopes */
        $scopes = $container->getParameter(RulesServices::SCOPES_PARAMETER);
        $builtIn = (bool) $container->getParameter(RulesServices::BUILT_IN_PARAMETER);
        $byScope = array_fill_keys($scopes, []);

        foreach ($container->findTaggedServiceIds(RulesServices::CONDITION_TYPE_TAG) as $id => $tags) {
            $named = [];
            $everywhere = false;

            foreach ($tags as $tag) {
                $scope = \is_array($tag) ? $tag['scope'] ?? null : null;

                if (null === $scope) {
                    $everywhere = true;

                    continue;
                }

                if (!\is_string($scope) || !\array_key_exists($scope, $byScope)) {
                    throw new InvalidArgumentException(\sprintf('The condition type "%s" is tagged for the scope "%s", which phil_rules.scopes does not declare.', $id, \is_string($scope) ? $scope : get_debug_type($scope)));
                }

                $named[$scope] = true;
            }

            foreach ($everywhere ? $scopes : array_keys($named) as $scope) {
                $byScope[$scope][] = new Reference($id);
            }
        }

        $registries = [];

        foreach ($byScope as $scope => $types) {
            $registries[$scope] = new Definition(ConditionTypes::class)
                ->setFactory([RulesServices::class, 'conditionTypes'])
                ->setArguments([$builtIn, $types]);
        }

        $container->getDefinition(RuleScopes::class)->replaceArgument(0, $registries);
    }
}
