<?php

declare(strict_types=1);

namespace Phil\RulesBundle;

use Override;
use Phil\RulesBundle\Application\RuleBook;
use Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface;
use Phil\RulesBundle\Domain\Model\NamedRule;
use Phil\RulesBundle\Infrastructure\Console\ListRulesCommand;
use Phil\RulesBundle\Infrastructure\DependencyInjection\ConditionTypesPass;
use Phil\RulesBundle\Infrastructure\DependencyInjection\RulesServices;
use Phil\RulesBundle\Infrastructure\Doctrine\DoctrineNamedRuleRepository;
use Phil\RulesBundle\Infrastructure\Security\RuleVoter;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * Named rules on phil/rules in a Symfony application: scopes that each accept their own condition types — the generic
 * comparisons and the types the application and its packages tag —, rules stored by name in Doctrine against the
 * revision their editor read, compiled once per request, the facts of tagged providers, the attribute `rule:<name>` of
 * Symfony Security, and commands that check rule files, list the stored rules and describe the types.
 *
 * ```yaml
 * phil_rules:
 *     scopes: [course.access, commerce.price]
 * ```
 */
final class PhilRulesBundle extends AbstractBundle implements CompilerPassInterface
{
    #[Override]
    protected string $extensionAlias = 'phil_rules';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('scopes')
                    ->info('The scopes rules belong to, each with its own condition types: lowercase words joined by ".", "_" or "-".')
                    ->scalarPrototype()
                        ->validate()
                            ->ifTrue(static fn (mixed $scope): bool => !\is_string($scope) || \strlen($scope) > NamedRule::SCOPE_LENGTH || 1 !== preg_match(NamedRule::SCOPE_PATTERN, $scope))
                            ->thenInvalid('A scope is lowercase words of letters and digits joined by ".", "_" or "-", 64 bytes at most; %s is not.')
                        ->end()
                    ->end()
                ->end()
                ->booleanNode('built_in')
                    ->info('Whether every scope accepts the generic comparisons of phil/rules: fact.equals, fact.in, fact.contains, fact.compare, fact.present, date.compare.')
                    ->defaultTrue()
                ->end()
                ->arrayNode('limits')
                    ->info('The bounds of every rule, read or stored.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('max_bytes')->info('The largest JSON form of a rule, in bytes.')->min(1)->max(1048576)->defaultValue(65536)->end()
                        ->integerNode('max_depth')->info('How deeply conditions nest.')->min(1)->max(64)->defaultValue(16)->end()
                        ->integerNode('max_nodes')->info('How many conditions a rule holds.')->min(1)->max(10000)->defaultValue(256)->end()
                        ->integerNode('max_evaluations')->info('How many leaves one evaluation evaluates.')->min(1)->max(100000)->defaultValue(256)->end()
                    ->end()
                ->end()
                ->booleanNode('storage')
                    ->info('Whether the named rules are stored with Doctrine, when the ORM is installed; false to alias NamedRuleRepositoryInterface to a store of your own.')
                    ->defaultTrue()
                ->end()
                ->integerNode('rules_per_request')
                    ->info('How many compiled rules one request keeps, the oldest compiled forgotten first.')
                    ->min(1)->max(100000)
                    ->defaultValue(256)
                ->end()
            ->end();
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new ConditionTypesPass());
        $container->addCompilerPass($this);
    }

    /**
     * Removes the Doctrine store without DoctrineBundle, and what reads the stored rules when no store is registered.
     */
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(DoctrineNamedRuleRepository::class) && !$container->has('doctrine.orm.entity_manager')) {
            $container->removeDefinition(DoctrineNamedRuleRepository::class);

            if ($container->hasAlias(NamedRuleRepositoryInterface::class) && DoctrineNamedRuleRepository::class === (string) $container->getAlias(NamedRuleRepositoryInterface::class)) {
                $container->removeAlias(NamedRuleRepositoryInterface::class);
            }
        }

        if ($container->has(NamedRuleRepositoryInterface::class)) {
            return;
        }

        foreach ([RuleBook::class, RuleVoter::class, ListRulesCommand::class] as $id) {
            $container->removeDefinition($id);
        }
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('doctrine')) {
            return;
        }

        foreach ($builder->getExtensionConfig('phil_rules') as $config) {
            if (\is_array($config) && false === ($config['storage'] ?? null)) {
                return;
            }
        }

        $container->extension('doctrine', ['orm' => ['mappings' => ['PhilRulesBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\RulesBundle\Domain\Model',
        ]]]]);
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{scopes: list<string>, built_in: bool, limits: array{max_bytes: int<1, 1048576>, max_depth: int<1, 64>, max_nodes: int<1, 10000>, max_evaluations: int<1, 100000>}, storage: bool, rules_per_request: int<1, 100000>} $config */
        RulesServices::register($builder, $config);
    }
}
