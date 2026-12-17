<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle;

use DateTimeZone;
use Override;
use Phil\ContentTemplates\Contract\TemplateStoreInterface;
use Phil\ContentTemplates\InMemoryTemplateStore;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\ContentTemplatesSchemaListener;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\DbalTemplateStore;
use Phil\ContentTemplatesBundle\Infrastructure\Http\ChooseController;
use Phil\ContentTemplatesBundle\Infrastructure\Http\Pages;
use Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies;
use Phil\ContentTemplatesBundle\Integration\Moderation\TemplateModerationReplies;
use Phil\HelpdeskBundle\PhilHelpdeskBundle;
use Phil\ModerationBundle\Application\Contract\CurrentModerator;
use Phil\ModerationBundle\PhilModerationBundle;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Wires phil/content-templates into Symfony: `TemplateLibrary` and `TemplateRenderer` on a store in Doctrine DBAL; with
 * `chooser`, the page where a person picks a template side by side with its preview. When phil/helpdesk-bundle or
 * phil/moderation-bundle is registered, the adapter that draws its replies from the templates.
 *
 * ```yaml
 * phil_content_templates:
 *     chooser:
 *         enabled: true
 *         use_route: app_page_new_from_template
 * ```
 *
 * @phpstan-type Chooser array{enabled: bool, layout: string, use_route: ?string, timezone: string}
 * @phpstan-type Config array{enabled: bool, store: string, connection: string, chooser: Chooser, replies: array{timezone: string}}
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
                ->arrayNode('replies')
                    ->info('The replies of phil/helpdesk-bundle and phil/moderation-bundle drawn from the templates.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('timezone')
                            ->info('The timezone of the dates in a reply.')
                            ->cannotBeEmpty()
                            ->defaultValue('UTC')
                            ->validate()
                                ->ifNotInArray(DateTimeZone::listIdentifiers())
                                ->thenInvalid('%s is not a timezone.')
                            ->end()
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

        $timezone = new Definition(DateTimeZone::class, [$config['replies']['timezone']]);

        if ($this->registered($builder, PhilHelpdeskBundle::class)) {
            $services->set(TemplateCannedReplies::class)->args([new Reference(TemplateLibrary::class), $timezone])->public();
        }

        if ($this->registered($builder, PhilModerationBundle::class)) {
            $services->set(TemplateModerationReplies::class)
                ->args([new Reference(TemplateLibrary::class), new Reference(CurrentModerator::class), $timezone])
                ->public();
        }
    }

    /**
     * Whether a bundle this one only suggests is installed and, when the kernel lists its bundles, registered: an
     * adapter would otherwise reach services nobody defines.
     *
     * @param class-string $bundle
     */
    private function registered(ContainerBuilder $builder, string $bundle): bool
    {
        if (!class_exists($bundle)) {
            return false;
        }

        if (!$builder->hasParameter('kernel.bundles')) {
            return true;
        }

        /** @var array<string, class-string> $bundles */
        $bundles = $builder->getParameter('kernel.bundles');

        return \in_array($bundle, $bundles, true);
    }
}
