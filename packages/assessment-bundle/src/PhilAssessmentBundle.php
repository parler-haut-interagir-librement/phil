<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle;

use Override;
use Phil\AssessmentBundle\Infrastructure\DependencyInjection\AssessmentServices;
use Phil\AssessmentBundle\Infrastructure\DependencyInjection\CsrfProtectionPass;
use Phil\AssessmentBundle\Infrastructure\Http\Pages;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * Assessments on phil/assessment in a Symfony application: the bank, the assessments and the attempts stored through
 * Doctrine DBAL, the attempt screens in Twig with Stimulus and a deadline kept by the server, the markers' pages, the
 * administration of the bank with the CSV import, voters for taking, marking and managing, and the attempts in the
 * export and erasure of phil/privacy-bundle.
 *
 * ```yaml
 * phil_assessment:
 *     grace_seconds: 10
 *     roles: { grader: ROLE_TEACHER, manager: ROLE_ADMIN }
 * ```
 */
final class PhilAssessmentBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_assessment';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new CsrfProtectionPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('connection')->info('The Doctrine connection of the tables.')->cannotBeEmpty()->defaultValue('default')->end()
                ->integerNode('grace_seconds')->info('The seconds after the deadline during which an answer the network delayed is still recorded.')->min(0)->max(120)->defaultValue(10)->end()
                ->scalarNode('person')->info('The service giving the person signed in, a CurrentPerson; the user of Symfony Security when null.')->defaultNull()->end()
                ->booleanNode('pages')->info('Whether the bundle registers its pages, with Twig.')->defaultTrue()->end()
                ->scalarNode('layout')->info('The template the pages extend, which defines the blocks title and content.')->cannotBeEmpty()->defaultValue(Pages::DEFAULT_LAYOUT)->end()
                ->arrayNode('roles')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('take')->info('The role a person needs to take an assessment; any person signed in when null.')->defaultNull()->end()
                        ->scalarNode('grader')->info('The role of the markers, who mark essays and see every result.')->cannotBeEmpty()->defaultValue('ROLE_ASSESSMENT_GRADER')->end()
                        ->scalarNode('manager')->info('The role of the managers of the bank.')->cannotBeEmpty()->defaultValue('ROLE_ASSESSMENT_MANAGER')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{connection: string, grace_seconds: int, person: ?string, pages: bool, layout: string, roles: array{take: ?string, grader: string, manager: string}} $config */
        AssessmentServices::register($builder, $config);
    }
}
