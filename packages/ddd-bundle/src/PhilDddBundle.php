<?php

declare(strict_types=1);

namespace Phil\DddBundle;

use Override;
use Phil\Ddd\Bus\CommandBus;
use Phil\Ddd\Bus\QueryBus;
use Phil\Ddd\Identifier\Identifier;
use Phil\DddBundle\Application\Attribute\AsCommandHandler;
use Phil\DddBundle\Application\Attribute\AsQueryHandler;
use Phil\DddBundle\Infrastructure\DependencyInjection\ContextMappings;
use Phil\DddBundle\Infrastructure\DependencyInjection\ContextPlacement;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierTypesPass;
use Phil\DddBundle\Infrastructure\HttpKernel\IdentifierValueResolver;
use Phil\DddBundle\Infrastructure\Maker\MakeDddCommand;
use Phil\DddBundle\Infrastructure\Maker\MakeDddContext;
use Phil\DddBundle\Infrastructure\Maker\MakeDddEvent;
use Phil\DddBundle\Infrastructure\Maker\MakeDddIdentifier;
use Phil\DddBundle\Infrastructure\Maker\MakeDddQuery;
use Phil\DddBundle\Infrastructure\Messenger\HandlerAutoconfiguration;
use Phil\DddBundle\Infrastructure\Messenger\MessengerCommandBus;
use Phil\DddBundle\Infrastructure\Messenger\MessengerQueryBus;
use Phil\DddBundle\Infrastructure\Serializer\IdentifierNormalizer;
use Symfony\Bundle\MakerBundle\Maker\AbstractMaker;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configuration;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\Config\Resource\GlobResource;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * The Symfony side of phil/ddd: the Messenger adapters of its two bus ports, and the attributes that decide the bus.
 *
 * **The query bus is optional, and off by default.** Without `query_bus`, a query handler is a service called
 * directly: there is no `QueryBus` to inject, and `#[AsQueryHandler]` adds no tag. Naming a bus wires both.
 *
 * **The bundle does not declare the Messenger buses themselves.** Their middleware — `doctrine_transaction`
 * on commands, no transaction on queries — is a decision of the application, and it reads in the
 * application's `messenger.yaml`. The bundle only plugs into it through the configured service ids.
 *
 * Four integrations follow the packages the application installs: one Doctrine type per identifier class with
 * DoctrineBundle, the controller argument resolver of identifiers with `symfony/http-kernel`, the identifier normaliser
 * with `symfony/serializer`, and the `make:ddd:*` commands with `symfony/maker-bundle`.
 *
 * **Every subclass of `Identifier` the container scans is a resource, never a service.** It carries the
 * `phil_ddd.identifier` resource tag, which `IdentifierTypesPass` reads to register its Doctrine type.
 *
 * **Each context holds what it displays.** In the `Infrastructure/` of every context under the source directory,
 * `translations/` is prepended to the translator paths, `templates/` to the Twig paths and `assets/` to the AssetMapper
 * paths, the last two under the name of the context, in snake_case for the assets, and `assets/controllers/` to the
 * Stimulus controller paths. Its `Domain/` is prepended to the Doctrine mappings, by attributes. Each needs its
 * extension, and the application's own configuration is merged after it.
 *
 * **`context_placement`, off by default, makes these places the only ones**: the build of the container stops on a
 * template, a script, a catalog or an entity that is anywhere else.
 */
final class PhilDddBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_ddd';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('command_bus')
                    ->info('Service id of the Messenger bus that carries commands; it must be transactional.')
                    ->defaultValue('command.bus')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('query_bus')
                    ->info('Service id of the Messenger bus that carries queries, which must not be transactional; null, the default, leaves the query bus out.')
                    ->defaultNull()
                ->end()
                ->append($this->contextFolderNode('context_translations', 'Adds the Infrastructure/translations/ folder of each context to the translator paths.'))
                ->append($this->contextFolderNode('context_assets', 'Adds the Infrastructure/assets/ folder of each context to the AssetMapper paths, under the name of the context in snake_case, and its controllers/ to the Stimulus controller paths.'))
                ->append($this->contextFolderNode('context_templates', 'Adds the Infrastructure/templates/ folder of each context to the Twig paths, in the namespace of the context.'))
                ->append($this->contextMappingsNode())
                ->append($this->contextPlacementNode())
            ->end();
    }

    /**
     * Prepended, so that the application's configuration still decides, `enabled: false` included. Nothing is prepended
     * when no context has the folder: an application without one sees no change.
     */
    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $translations = $this->contextFolders($builder, 'translation', 'translations');

        if ([] !== $translations) {
            $builder->prependExtensionConfig('translation', ['paths' => array_keys($translations)]);
        }

        $templates = $this->contextFolders($builder, 'twig', 'templates');

        if ([] !== $templates) {
            $builder->prependExtensionConfig('twig', ['paths' => $templates]);
        }

        $assets = $this->contextFolders($builder, 'asset_mapper', 'assets');

        if ([] !== $assets) {
            $builder->prependExtensionConfig('asset_mapper', ['paths' => array_map(Container::underscore(...), $assets)]);
            $this->prependControllers($builder, array_keys($assets));
        }

        $domains = $this->contextFolders($builder, 'doctrine', 'mappings', 'Domain');

        if ([] !== $domains) {
            /** @var array{namespace: string} $option */
            $option = $this->processed($builder)['context_mappings'];
            /** @var list<array<array-key, mixed>> $configs */
            $configs = $builder->getExtensionConfig('doctrine');
            $doctrine = new ContextMappings($configs)->configuration($domains, trim($option['namespace'], '\\'));

            if ([] !== $doctrine) {
                $builder->prependExtensionConfig('doctrine', $doctrine);
            }
        }
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        // Between the autoconfiguration, which tags the identifiers, and DoctrineBundle's registration of the tagged
        // types.
        $container->addCompilerPass(new IdentifierTypesPass());
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $this->checkPlacement($config, $builder);

        $commandBus = $this->busId($config, 'command_bus');

        $services = $container->services();

        $services->set(MessengerCommandBus::class)
            ->args([service($commandBus)]);
        $services->alias(CommandBus::class, MessengerCommandBus::class);

        // The attributes decide the bus. Without this, a handler lands on every bus, and a command handled on the
        // query bus loses its transaction — silently.
        $builder->registerAttributeForAutoconfiguration(AsCommandHandler::class, new HandlerAutoconfiguration($commandBus));

        if (null !== $config['query_bus']) {
            $queryBus = $this->busId($config, 'query_bus');

            $services->set(MessengerQueryBus::class)
                ->args([service($queryBus)]);
            $services->alias(QueryBus::class, MessengerQueryBus::class);

            $builder->registerAttributeForAutoconfiguration(AsQueryHandler::class, new HandlerAutoconfiguration($queryBus));
        }

        $builder->registerForAutoconfiguration(Identifier::class)
            ->addResourceTag(IdentifierTypesPass::TAG);

        if (interface_exists(ValueResolverInterface::class)) {
            // Named after its class: `#[ValueResolver(IdentifierValueResolver::class, disabled: true)]` opts out.
            $services->set(IdentifierValueResolver::class)
                ->tag('controller.argument_value_resolver', ['name' => IdentifierValueResolver::class]);
        }

        if (interface_exists(NormalizerInterface::class)) {
            $services->set(IdentifierNormalizer::class)
                ->tag('serializer.normalizer');
        }

        if (class_exists(AbstractMaker::class)) {
            foreach ([MakeDddContext::class, MakeDddIdentifier::class, MakeDddCommand::class, MakeDddQuery::class, MakeDddEvent::class] as $maker) {
                $services->set($maker)
                    ->tag('maker.command');
            }

            foreach ([MakeDddContext::class, MakeDddQuery::class] as $maker) {
                $services->get($maker)
                    ->args([null !== $config['query_bus']]);
            }
        }
    }

    private function contextFolderNode(string $name, string $info): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition($name);
        $node
            ->info($info)
            ->canBeDisabled()
            ->children()
                ->scalarNode('source_directory')
                    ->info('The directory that holds one folder per context; a path or a parameter, not an env var.')
                    ->defaultValue('%kernel.project_dir%/src')
                    ->cannotBeEmpty()
                ->end()
            ->end();

        return $node;
    }

    private function contextMappingsNode(): ArrayNodeDefinition
    {
        $node = $this->contextFolderNode('context_mappings', 'Maps the Domain/ folder of each context by Doctrine attributes, under the name of the context.');
        $node
            ->children()
                ->scalarNode('namespace')
                    ->info('The namespace of the source directory.')
                    ->defaultValue('App')
                    ->cannotBeEmpty()
                ->end()
            ->end();

        return $node;
    }

    private function contextPlacementNode(): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition('context_placement');
        $node
            ->info('Stops the build of the container when a template, a script, a catalog or an entity is out of the folder its context holds it in.')
            ->canBeEnabled()
            ->children()
                ->scalarNode('source_directory')
                    ->info('The directory that holds one folder per context; a path or a parameter, not an env var.')
                    ->defaultValue('%kernel.project_dir%/src')
                    ->cannotBeEmpty()
                ->end()
            ->end();

        return $node;
    }

    /**
     * @param array<array-key, mixed> $config
     */
    private function checkPlacement(array $config, ContainerBuilder $builder): void
    {
        $option = $config['context_placement'] ?? null;

        if (!\is_array($option) || true !== ($option['enabled'] ?? null)) {
            return;
        }

        $source = $builder->getParameterBag()->resolveValue($option['source_directory'] ?? null);
        $project = $builder->getParameterBag()->resolveValue('%kernel.project_dir%');

        if (!\is_string($source) || !\is_string($project)) {
            throw new InvalidConfigurationException('"phil_ddd.context_placement.source_directory" must be a path.');
        }

        new ContextPlacement($builder, $project)->check($source);
    }

    /**
     * The configuration, processed before the extension loads: it is processed again then, after every prepend.
     *
     * @return array<string, mixed>
     */
    private function processed(ContainerBuilder $builder): array
    {
        /** @var array<string, mixed> */
        return new Processor()->processConfiguration(
            new Configuration($this, $builder, $this->extensionAlias),
            $builder->getExtensionConfig($this->extensionAlias),
        );
    }

    /**
     * The folders of the contexts that exist, since the extensions refuse a path that is not a directory. The
     * resources rebuild the container in debug when the source directory, or the folder of a context, appears.
     *
     * @param string      $kind   what the option is named after, `context_<kind>`
     * @param string|null $folder below the context, `Infrastructure/<kind>` by default
     *
     * @return array<string, string> the name of the context, by path
     */
    private function contextFolders(ContainerBuilder $builder, string $extension, string $kind, ?string $folder = null): array
    {
        if (!$builder->hasExtension($extension)) {
            return [];
        }

        /** @var array{enabled: bool, source_directory: string} $option */
        $option = $this->processed($builder)['context_'.$kind];

        if (!$option['enabled']) {
            return [];
        }

        $directory = $builder->getParameterBag()->resolveValue($option['source_directory']);

        if (!\is_string($directory)) {
            return [];
        }

        if (!is_dir($directory)) {
            $builder->addResource(new FileExistenceResource($directory));

            return [];
        }

        $pattern = '/*/'.($folder ?? 'Infrastructure/'.$kind);
        $builder->addResource(new GlobResource($directory, $pattern, false, true));

        $folders = glob($directory.$pattern);
        $folders = false === $folders ? [] : array_filter($folders, is_dir(...));

        return array_combine($folders, array_map(static fn (string $path): string => explode('/', substr($path, \strlen($directory) + 1))[0], $folders));
    }

    /**
     * StimulusBundle takes an identifier from the path below a controller path, with no prefix to configure: the folder
     * below `controllers/` is what carries the context, `controllers/ordering/preview_controller.js` as
     * `ordering--preview`.
     *
     * @param list<string> $assets
     */
    private function prependControllers(ContainerBuilder $builder, array $assets): void
    {
        if (!$builder->hasExtension('stimulus')) {
            return;
        }

        $paths = $this->existing($builder, array_map(static fn (string $path): string => $path.'/controllers', $assets));

        if ([] === $paths) {
            return;
        }

        // Any configured path replaces the default one of StimulusBundle, which the application still counts on.
        if ([] === array_column($builder->getExtensionConfig('stimulus'), 'controller_paths')) {
            $default = $builder->getParameterBag()->resolveValue('%kernel.project_dir%/assets/controllers');
            $paths = [...$paths, ...$this->existing($builder, \is_string($default) ? [$default] : [])];
        }

        $builder->prependExtensionConfig('stimulus', ['controller_paths' => $paths]);
    }

    /**
     * The directories that exist; each one is watched, so that the container is rebuilt in debug when it appears.
     *
     * @param list<string> $paths
     *
     * @return list<string>
     */
    private function existing(ContainerBuilder $builder, array $paths): array
    {
        foreach ($paths as $path) {
            $builder->addResource(new FileExistenceResource($path));
        }

        return array_values(array_filter($paths, is_dir(...)));
    }

    /**
     * A scalar node also accepts an integer or a boolean; a service id is only ever a non-empty string.
     *
     * @param array<array-key, mixed> $config
     */
    private function busId(array $config, string $key): string
    {
        $id = $config[$key] ?? null;

        if (!\is_string($id) || '' === $id) {
            throw new InvalidConfigurationException(\sprintf('"phil_ddd.%s" must be a service id.', $key));
        }

        return $id;
    }
}
