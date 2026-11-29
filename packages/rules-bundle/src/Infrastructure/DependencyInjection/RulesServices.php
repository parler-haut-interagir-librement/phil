<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Infrastructure\DependencyInjection;

use Doctrine\ORM\EntityManagerInterface;
use Phil\Rules\Limits;
use Phil\Rules\Type\ConditionType;
use Phil\Rules\Type\ConditionTypes;
use Phil\RulesBundle\Application\Contract\FactProviderInterface;
use Phil\RulesBundle\Application\RuleBook;
use Phil\RulesBundle\Application\RuleScopes;
use Phil\RulesBundle\Application\ScopeFacts;
use Phil\RulesBundle\Attribute\AsConditionType;
use Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface;
use Phil\RulesBundle\Infrastructure\Console\DescribeTypesCommand;
use Phil\RulesBundle\Infrastructure\Console\LintRuleCommand;
use Phil\RulesBundle\Infrastructure\Console\ListRulesCommand;
use Phil\RulesBundle\Infrastructure\Doctrine\DoctrineNamedRuleRepository;
use Phil\RulesBundle\Infrastructure\Security\RuleVoter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * The bundle's services: the scopes and their registries, the facts of the tagged providers, the rule book and its
 * Doctrine store when storage is on, the voter when Symfony Security is there, and the commands when the Console is.
 *
 * @phpstan-type Config array{
 *     scopes: list<string>,
 *     built_in: bool,
 *     limits: array{max_bytes: int<1, 1048576>, max_depth: int<1, 64>, max_nodes: int<1, 10000>, max_evaluations: int<1, 100000>},
 *     storage: bool,
 *     rules_per_request: int<1, 100000>,
 * }
 */
final class RulesServices
{
    /** The tag of the condition types, with an optional `scope`; `#[AsConditionType]` adds it. */
    public const string CONDITION_TYPE_TAG = 'phil_rules.condition_type';

    /** The tag of the fact providers, `FactProviderInterface`, added by autoconfiguration. */
    public const string FACT_PROVIDER_TAG = 'phil_rules.fact_provider';

    public const string SCOPES_PARAMETER = 'phil_rules.scopes';

    public const string BUILT_IN_PARAMETER = 'phil_rules.built_in';

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $container->setParameter(self::SCOPES_PARAMETER, array_values(array_unique($config['scopes'])));
        $container->setParameter(self::BUILT_IN_PARAMETER, $config['built_in']);
        $container->registerForAutoconfiguration(FactProviderInterface::class)->addTag(self::FACT_PROVIDER_TAG);
        $container->registerAttributeForAutoconfiguration(
            AsConditionType::class,
            static function (ChildDefinition $definition, AsConditionType $attribute): void {
                // Without scope, the type serves every scope.
                foreach ([] === $attribute->scopes ? [[]] : array_map(static fn (string $scope): array => ['scope' => $scope], $attribute->scopes) as $tag) {
                    $definition->addTag(self::CONDITION_TYPE_TAG, $tag);
                }
            },
        );

        $limits = $config['limits'];
        $container->register('phil_rules.limits', Limits::class)
            ->setArguments([$limits['max_bytes'], $limits['max_depth'], $limits['max_nodes'], $limits['max_evaluations']]);
        // The registries are filled in by ConditionTypesPass, once every tagged type is known.
        $container->register(RuleScopes::class, RuleScopes::class)
            ->setArguments([[], new Reference('phil_rules.limits')])
            ->setPublic(true);
        $container->register(ScopeFacts::class, ScopeFacts::class)
            ->setArguments([new TaggedIteratorArgument(self::FACT_PROVIDER_TAG)])
            ->setPublic(true);

        if ($config['storage'] && interface_exists(EntityManagerInterface::class)) {
            $container->register(DoctrineNamedRuleRepository::class, DoctrineNamedRuleRepository::class)
                ->setArguments([new Reference('doctrine.orm.entity_manager')]);
            $container->setAlias(NamedRuleRepositoryInterface::class, DoctrineNamedRuleRepository::class)->setPublic(true);
        }

        $container->register(RuleBook::class, RuleBook::class)
            ->setArguments([
                new Reference(NamedRuleRepositoryInterface::class),
                new Reference(RuleScopes::class),
                new Reference('clock'),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                $config['rules_per_request'],
            ])
            ->addTag('kernel.reset', ['method' => 'reset'])
            ->setPublic(true);

        if (class_exists(Voter::class)) {
            $container->register(RuleVoter::class, RuleVoter::class)
                ->setArguments([new Reference(RuleBook::class), new Reference(ScopeFacts::class)])
                ->addTag('security.voter');
        }

        if (class_exists(Command::class)) {
            $container->register(LintRuleCommand::class, LintRuleCommand::class)
                ->setArguments([new Reference(RuleScopes::class)])
                ->addTag('console.command', ['command' => 'phil:rules:lint']);
            $container->register(DescribeTypesCommand::class, DescribeTypesCommand::class)
                ->setArguments([new Reference(RuleScopes::class)])
                ->addTag('console.command', ['command' => 'phil:rules:types']);
            $container->register(ListRulesCommand::class, ListRulesCommand::class)
                ->setArguments([new Reference(NamedRuleRepositoryInterface::class), new Reference(RuleScopes::class)])
                ->addTag('console.command', ['command' => 'phil:rules:list']);
        }
    }

    /**
     * The registry of one scope: the generic comparisons when enabled, then the scope's tagged types.
     *
     * @param list<ConditionType> $types
     */
    public static function conditionTypes(bool $builtIn, array $types): ConditionTypes
    {
        return $builtIn ? ConditionTypes::builtIn()->with(...$types) : new ConditionTypes(...$types);
    }
}
