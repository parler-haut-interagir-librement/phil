<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle;

use Override;
use Phil\ContentTemplates\Contract\TemplateStoreInterface;
use Phil\ContentTemplates\InMemoryTemplateStore;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\ContentTemplatesSchemaListener;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\DbalTemplateStore;
use Phil\ContentTemplatesBundle\Infrastructure\Http\ChooseController;
use Phil\ContentTemplatesBundle\Infrastructure\Http\Pages;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Wires phil/content-templates into Symfony: `TemplateLibrary` and `TemplateRenderer` on a store in Doctrine DBAL; with
 * `chooser`, the page where a person picks a template side by side with its preview.
 *
 * ```yaml
 * phil_content_templates:
 *     chooser:
 *         enabled: true
 *         use_route: app_page_new_from_template
 * ```
 *
 * @phpstan-type Chooser array{enabled: bool, layout: string, use_route: ?string, timezone: string}
 * @phpstan-type Config array{enabled: bool, store: string, connection: string, chooser: Chooser}
 */
final class PhilContentTemplatesBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_content_templates';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where the templates and their defaults are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->arrayNode('chooser')
                    ->info('The page where a person picks a template, behind the attribute PHIL_CONTENT_TEMPLATES_CHOOSE.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('layout')
                            ->info('The template the page extends, which defines the blocks "title" and "content_templates".')
                            ->cannotBeEmpty()
                            ->defaultValue('@PhilContentTemplates/layout.html.twig')
                        ->end()
                        ->scalarNode('use_route')
                            ->info("The application's route that uses the template picked, given the parameters template, purpose, type and id; none shows no link.")
                            ->defaultNull()
                        ->end()
                        ->scalarNode('timezone')
                            ->info('The timezone of the dates in a preview.')
                            ->cannotBeEmpty()
                            ->defaultValue('UTC')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_content_templates.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryTemplateStore::class);
            $services->alias(TemplateStoreInterface::class, InMemoryTemplateStore::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalTemplateStore::class)->args([$connection]);
            $services->alias(TemplateStoreInterface::class, DbalTemplateStore::class)->public();
            $services->set(ContentTemplatesSchemaListener::class)
                ->args([$connection])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        }

        $services->set(TemplateRenderer::class)->args([new Reference('clock')])->public();
        $services->set(TemplateLibrary::class)
            ->args([new Reference(TemplateStoreInterface::class), new Reference(TemplateRenderer::class)])
            ->public();

        if ($config['chooser']['enabled']) {
            $chooser = $config['chooser'];
            $services->set(Pages::class)->args([new Reference('twig'), $chooser['layout']]);
            $services->set(ChooseController::class)
                ->args([
                    new Reference(TemplateLibrary::class),
                    new Reference(TemplateRenderer::class),
                    new Reference('security.authorization_checker'),
                    new Reference(Pages::class),
                    new Reference('router'),
                    $chooser['use_route'],
                    $chooser['timezone'],
                ])
                ->public()
                ->tag('controller.service_arguments');
        }
    }
}
