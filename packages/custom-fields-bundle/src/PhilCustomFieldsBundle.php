<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle;

use Override;
use Phil\CustomFields\JsonCodec;
use Phil\CustomFields\PermissionCheckerInterface;
use Phil\CustomFields\Validator;
use Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface;
use Phil\CustomFieldsBundle\Application\Exposures;
use Phil\CustomFieldsBundle\Application\FieldValues;
use Phil\CustomFieldsBundle\Application\Schema;
use Phil\CustomFieldsBundle\Application\Schemas;
use Phil\CustomFieldsBundle\Infrastructure\Console\LintSchemasCommand;
use Phil\CustomFieldsBundle\Infrastructure\Form\CustomFieldsType;
use Phil\CustomFieldsBundle\Infrastructure\Schema\JsonFileSchemaSource;
use Phil\CustomFieldsBundle\Infrastructure\Security\SecurityPermissions;
use Phil\CustomFieldsBundle\Infrastructure\Twig\CustomFieldsExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Twig\Attribute\AsTwigFunction;

/**
 * `phil/custom-fields` in a Symfony application: schemas read from JSON files or from the application's own sources,
 * the edit form generated from a field set, the values a person sees in Twig, the permissions of restricted fields and
 * of the staff audience asked of Symfony Security, and a command that checks the schemas.
 *
 * ```yaml
 * phil_custom_fields:
 *     schemas:
 *         course:
 *             fields: '%kernel.project_dir%/config/custom_fields/course.json'
 *             kits: '%kernel.project_dir%/config/custom_fields/course.kits.json'
 *     staff_permission: ROLE_ADMIN
 * ```
 */
final class PhilCustomFieldsBundle extends AbstractBundle
{
    /** The tag of the schema sources, given to every service implementing SchemaSourceInterface. */
    public const string SOURCE_TAG = 'phil_custom_fields.schema_source';

    public const string FORM_THEME = '@PhilCustomFields/form/theme.html.twig';

    #[Override]
    protected string $extensionAlias = 'phil_custom_fields';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('schemas')
                    ->info('The schemas kept in JSON files, by name: the field set of each, and its kits, in the format of JsonCodec.')
                    ->useAttributeAsKey('name')
                    ->validate()
                        ->ifTrue(static fn (array $schemas): bool => array_any(array_keys($schemas), static fn (int|string $name): bool => 1 !== preg_match(Schema::NAME_PATTERN, (string) $name)))
                        ->thenInvalid('A schema name is lowercase letters, digits, "_", "-" and ".", from a letter, 64 characters at most: %s.')
                    ->end()
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('fields')
                                ->info('The JSON file of the field set.')
                                ->isRequired()
                                ->cannotBeEmpty()
                            ->end()
                            ->scalarNode('kits')
                                ->info('The JSON file of the kits, if the schema has any.')
                                ->defaultNull()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('staff_permission')
                    ->info('The permission of the staff audience, which sees internal fields and writes secret ones; null lets every page choose its audience.')
                    ->defaultValue('ROLE_ADMIN')
                ->end()
                ->integerNode('max_definition_bytes')
                    ->info('The largest JSON file of a field set or of kits read.')
                    ->min(64)->max(64_000_000)
                    ->defaultValue(JsonCodec::DEFAULT_MAX_BYTES)
                ->end()
                ->integerNode('max_related')
                    ->info('The most records of one relation a validation reads, for the aggregates of formulas.')
                    ->min(1)->max(1_000_000)
                    ->defaultValue(Validator::DEFAULT_MAX_RELATED)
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
        /** @var array{schemas: array<string, array{fields: string, kits: ?string}>, staff_permission: ?string, max_definition_bytes: int, max_related: int} $config */
        $builder->registerForAutoconfiguration(SchemaSourceInterface::class)->addTag(self::SOURCE_TAG);

        $builder->register(Validator::class, Validator::class)->setArguments([$config['max_related']]);
        $builder->register(JsonCodec::class, JsonCodec::class)->setArguments([$config['max_definition_bytes']]);
        $builder->register(JsonFileSchemaSource::class, JsonFileSchemaSource::class)
            ->setArguments([$config['schemas'], new Reference(JsonCodec::class), $config['max_definition_bytes']])
            ->addTag(self::SOURCE_TAG);
        $builder->register(Schemas::class, Schemas::class)
            ->setArguments([new TaggedIteratorArgument(self::SOURCE_TAG)])
            ->addTag('kernel.reset', ['method' => 'reset']);

        $builder->register(SecurityPermissions::class, SecurityPermissions::class)
            ->setArguments([new Reference('security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
        $builder->setAlias(PermissionCheckerInterface::class, SecurityPermissions::class);
        $builder->register(Exposures::class, Exposures::class)
            ->setArguments([new Reference(PermissionCheckerInterface::class), $config['staff_permission']]);
        $builder->register(FieldValues::class, FieldValues::class)
            ->setArguments([new Reference(Validator::class), new Reference(Exposures::class)]);

        $builder->register(CustomFieldsType::class, CustomFieldsType::class)
            ->setArguments([
                new Reference(Schemas::class),
                new Reference(FieldValues::class),
                new Reference(Exposures::class),
                new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->addTag('form.type');

        if (class_exists(AsTwigFunction::class)) {
            // TwigBundle turns a class of #[AsTwigFunction] methods into an extension, and the service into its runtime.
            $builder->register(CustomFieldsExtension::class, CustomFieldsExtension::class)
                ->setArguments([new Reference(Schemas::class), new Reference(FieldValues::class)])
                ->addTag('twig.attribute_extension')
                ->addTag('twig.runtime');
        }

        if (class_exists(AsCommand::class)) {
            $builder->register(LintSchemasCommand::class, LintSchemasCommand::class)
                ->setArguments([new Reference(Schemas::class)])
                ->addTag('console.command');
        }
    }
}
