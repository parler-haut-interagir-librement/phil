<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle;

use Override;
use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\AttributeLayoutReader;
use Phil\FieldLayout\LayoutJudge;
use Phil\FieldLayoutBundle\Application\BrowserRules;
use Phil\FieldLayoutBundle\Application\Contract\ContextProviderInterface;
use Phil\FieldLayoutBundle\Application\Contract\LayoutSourceInterface;
use Phil\FieldLayoutBundle\Application\LayoutContext;
use Phil\FieldLayoutBundle\Application\Layouts;
use Phil\FieldLayoutBundle\Infrastructure\Console\LintLayoutsCommand;
use Phil\FieldLayoutBundle\Infrastructure\Form\FieldLayoutType;
use Phil\FieldLayoutBundle\Infrastructure\Layout\ClassLayoutSource;
use Phil\FieldLayoutBundle\Infrastructure\Layout\FileLayoutSource;
use Phil\FieldLayoutBundle\Infrastructure\Security\SecurityContextProvider;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * `phil/field-layout` in a Symfony application: layouts read from YAML or JSON files, from attributes on a class or from
 * the application's own sources, the edit form laid out and judged on the server by them, its form theme, the context
 * variables given by Symfony Security or the application's providers, and a command that checks the layouts.
 *
 * ```yaml
 * phil_field_layout:
 *     layouts:
 *         course: '%kernel.project_dir%/config/field_layouts/course.yaml'
 *         learner: { class: App\Form\LearnerLayout, context: [is_staff] }
 *     permissions:
 *         is_staff: ROLE_ADMIN
 * ```
 */
final class PhilFieldLayoutBundle extends AbstractBundle
{
    /** The tag of the layout sources, given to every service implementing LayoutSourceInterface. */
    public const string SOURCE_TAG = 'phil_field_layout.layout_source';

    /** The tag of the context providers, given to every service implementing ContextProviderInterface. */
    public const string PROVIDER_TAG = 'phil_field_layout.context_provider';

    public const string FORM_THEME = '@PhilFieldLayout/form/theme.html.twig';

    /** A layout name: a lowercase letter, then up to 63 lowercase letters, digits, "_", "-" or ".". */
    public const string NAME_PATTERN = '/^[a-z][a-z0-9_.-]{0,63}$/D';

    #[Override]
    protected string $extensionAlias = 'phil_field_layout';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('layouts')
                    ->info('The layouts of the configuration, by name: a YAML or JSON file, or a class declaring its layout by attributes.')
                    ->useAttributeAsKey('name')
                    ->validate()
                        ->ifTrue(static fn (array $layouts): bool => array_any(array_keys($layouts), static fn (int|string $name): bool => 1 !== preg_match(self::NAME_PATTERN, (string) $name)))
                        ->thenInvalid('A layout name is a lowercase letter, then up to 63 lowercase letters, digits, "_", "-" or ".": %s.')
                    ->end()
                    ->arrayPrototype()
                        ->beforeNormalization()
                            ->ifString()
                            ->then(static fn (string $file): array => ['file' => $file])
                        ->end()
                        ->validate()
                            ->ifTrue(static fn (array $layout): bool => (null === $layout['file']) === (null === $layout['class']) || (null !== $layout['file'] && [] !== $layout['context']))
                            ->thenInvalid('A layout is a "file", or a "class" with its "context": %s.')
                        ->end()
                        ->children()
                            ->scalarNode('file')
                                ->info('The YAML (.yaml, .yml) or JSON (.json) file of the definition, which declares its own context.')
                                ->defaultNull()
                            ->end()
                            ->scalarNode('class')
                                ->info('The class declaring the layout by #[LayoutTab] and #[Place].')
                                ->defaultNull()
                            ->end()
                            ->arrayNode('context')
                                ->info('The context variables the conditions of the class may read.')
                                ->scalarPrototype()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('permissions')
                    ->info('Context variables given by Symfony Security, by name: true when the attribute is granted to the person.')
                    ->useAttributeAsKey('name')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->scalarNode('cache')
                    ->info('The cache pool that keeps the decoded definitions of the files between requests; null reads each file once per request.')
                    ->defaultValue('cache.system')
                ->end()
                ->integerNode('max_definition_bytes')
                    ->info('The largest file of a definition read.')
                    ->min(64)->max(64_000_000)
                    ->defaultValue(FileLayoutSource::DEFAULT_MAX_BYTES)
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('twig')) {
            $container->extension('twig', ['form_themes' => [self::FORM_THEME]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{layouts: array<string, array{file: ?string, class: ?string, context: list<string>}>, permissions: array<string, string>, cache: ?string, max_definition_bytes: int} $config */
        $files = [];
        $classes = [];

        foreach ($config['layouts'] as $name => $layout) {
            if (null === $layout['class']) {
                $files[$name] = (string) $layout['file'];
            } else {
                $classes[$name] = ['class' => $layout['class'], 'context' => $layout['context']];
            }
        }

        $builder->registerForAutoconfiguration(LayoutSourceInterface::class)->addTag(self::SOURCE_TAG);
        $builder->registerForAutoconfiguration(ContextProviderInterface::class)->addTag(self::PROVIDER_TAG);

        $builder->register(ArrayLayoutReader::class, ArrayLayoutReader::class);
        $builder->register(AttributeLayoutReader::class, AttributeLayoutReader::class)
            ->setArguments([new Reference(ArrayLayoutReader::class)]);
        $builder->register(LayoutJudge::class, LayoutJudge::class);
        $builder->register(BrowserRules::class, BrowserRules::class);

        $builder->register(FileLayoutSource::class, FileLayoutSource::class)
            ->setArguments([
                $files,
                $config['max_definition_bytes'],
                new Reference(ArrayLayoutReader::class),
                null === $config['cache'] ? null : new Reference($config['cache'], ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->addTag(self::SOURCE_TAG);
        $builder->register(ClassLayoutSource::class, ClassLayoutSource::class)
            ->setArguments([$classes, new Reference(AttributeLayoutReader::class)])
            ->addTag(self::SOURCE_TAG);
        $builder->register(Layouts::class, Layouts::class)
            ->setArguments([new TaggedIteratorArgument(self::SOURCE_TAG)])
            ->addTag('kernel.reset', ['method' => 'reset']);

        $builder->register(SecurityContextProvider::class, SecurityContextProvider::class)
            ->setArguments([$config['permissions'], new Reference('security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->addTag(self::PROVIDER_TAG);
        $builder->register(LayoutContext::class, LayoutContext::class)
            ->setArguments([new TaggedIteratorArgument(self::PROVIDER_TAG)]);

        $builder->register(FieldLayoutType::class, FieldLayoutType::class)
            ->setArguments([
                new Reference(Layouts::class),
                new Reference(LayoutContext::class),
                new Reference(LayoutJudge::class),
                new Reference(BrowserRules::class),
            ])
            ->addTag('form.type');

        if (class_exists(AsCommand::class)) {
            $builder->register(LintLayoutsCommand::class, LintLayoutsCommand::class)
                ->setArguments([new Reference(Layouts::class)])
                ->addTag('console.command');
        }
    }
}
