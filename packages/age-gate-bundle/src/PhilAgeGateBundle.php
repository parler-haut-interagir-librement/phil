<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle;

use Override;
use Phil\AgeGate\AgeBracket;
use Phil\AgeGate\AgeBrackets;
use Phil\AgeGate\Exception\InvalidAgeBracket;
use Phil\AgeGateBundle\Infrastructure\DependencyInjection\AgeGateServices;
use Phil\AgeGateBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The age gate of phil/age-gate in a Symfony application: the neutral form that asks for an age bracket, the answer
 * kept in the session for the visit, and the voter `PHIL_AGE_GATE`.
 *
 * ```yaml
 * phil_age_gate:
 *     thresholds: [14, 18]
 * ```
 */
final class PhilAgeGateBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_age_gate';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new RequirementsPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('thresholds')
                    ->info("The ages the brackets are cut at, increasing from 1 to 150; a content item's minimum age is one of them. Under 14, 14 to 17, 18 and over by default.")
                    ->integerPrototype()->end()
                    ->defaultValue([14, 18])
                    ->validate()->ifTrue(static fn (array $thresholds): bool => !self::cutsBrackets($thresholds))->thenInvalid(\sprintf('The thresholds are increasing ages from 1 to %d, such as [14, 18]; %%s is not.', AgeBracket::MAX_AGE))->end()
                ->end()
                ->scalarNode('store')
                    ->info("The application's service that keeps the visitor's age signal, an AgeSignalStore, in place of the session; the session when null.")
                    ->defaultNull()
                ->end()
                ->arrayNode('form')
                    ->info('The neutral age form and its answer, which need the CSRF protection of FrameworkBundle.')
                    ->canBeDisabled()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{thresholds: non-empty-list<int>, store: ?string, form: array{enabled: bool}} $config */
        AgeGateServices::register($builder, $config);
    }

    /**
     * @param array<array-key, mixed> $thresholds
     */
    private static function cutsBrackets(array $thresholds): bool
    {
        if ([] === $thresholds || !array_is_list($thresholds)) {
            return false;
        }

        try {
            /** @var non-empty-list<int> $thresholds */
            new AgeBrackets(...$thresholds);
        } catch (InvalidAgeBracket) {
            return false;
        }

        return true;
    }
}
