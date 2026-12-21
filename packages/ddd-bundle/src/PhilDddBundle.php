<?php

declare(strict_types=1);

namespace Phil\DddBundle;

use Override;
use Phil\Ddd\Bus\CommandBus;
use Phil\Ddd\Bus\QueryBus;
use Phil\Ddd\Identifier\Identifier;
use Phil\DddBundle\Application\Attribute\AsCommandHandler;
use Phil\DddBundle\Application\Attribute\AsQueryHandler;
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
use Symfony\Component\Config\Definition\Configuration;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\Config\Resource\GlobResource;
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
 * **Each context translates its own messages.** With the `translation` extension of `symfony/translation`, the
 * `Infrastructure/translations/` folder of every context under the source directory is prepended to its `paths`
 * (`framework.translator.paths`): the application's own configuration is merged after it, and can switch it off.
 */
final class PhilDddBundle extends AbstractBundle
{
    private const string TRANSLATION = 'translation';

    private const string CONTEXT_TRANSLATIONS = '/*/Infrastructure/translations';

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
                ->arrayNode('context_translations')
                    ->info('Adds the Infrastructure/translations/ folder of each context to the translator paths.')
                    ->canBeDisabled()
                    ->children()
                        ->scalarNode('source_directory')
                            ->info('The directory that holds one folder per context; a path or a parameter, not an env var.')
                            ->defaultValue('%kernel.project_dir%/src')
                            ->cannotBeEmpty()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Prepended, so that the application's `translation` configuration still decides, `enabled: false` included.
     * Nothing is prepended when no context has the folder: an application without one sees no change.
     */
    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension(self::TRANSLATION)) {
            return;
        }

        $paths = $this->contextTranslationPaths($builder);

        if ([] !== $paths) {
            $builder->prependExtensionConfig(self::TRANSLATION, ['paths' => $paths]);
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

    /**
     * The folders that exist: `translation` refuses a path that is not a directory. The resources rebuild the
     * container in debug when the source directory, or a catalog of a context, appears.
     *
     * @return list<string>
     */
    private function contextTranslationPaths(ContainerBuilder $builder): array
    {
        // Processed again here: the extension processes it only when it loads, after every prepend.
        /** @var array{context_translations: array{enabled: bool, source_directory: string}} $config */
        $config = new Processor()->processConfiguration(
            new Configuration($this, $builder, $this->extensionAlias),
            $builder->getExtensionConfig($this->extensionAlias),
        );

        if (!$config['context_translations']['enabled']) {
            return [];
        }

        $directory = $builder->getParameterBag()->resolveValue($config['context_translations']['source_directory']);

        if (!\is_string($directory)) {
            return [];
        }

        if (!is_dir($directory)) {
            $builder->addResource(new FileExistenceResource($directory));

            return [];
        }

        $builder->addResource(new GlobResource($directory, self::CONTEXT_TRANSLATIONS.'/*', false));

        $folders = glob($directory.self::CONTEXT_TRANSLATIONS);

        return false === $folders ? [] : array_values(array_filter($folders, is_dir(...)));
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
