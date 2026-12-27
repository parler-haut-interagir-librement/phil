<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle;

use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface;
use Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface;
use Phil\ProfilesBundle\Application\LinkVerifier;
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;
use Phil\ProfilesBundle\Domain\Identifier;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Infrastructure\Access\OpenProfileAccess;
use Phil\ProfilesBundle\Infrastructure\Access\UserBlocksProfileAccess;
use Phil\ProfilesBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ProfilesBundle\Infrastructure\Doctrine\DoctrineProfileRepository;
use Phil\ProfilesBundle\Infrastructure\Http\HttpLinkChecker;
use Phil\ProfilesBundle\Infrastructure\Memory\InMemoryProfileRepository;
use Phil\ProfilesBundle\Infrastructure\Privacy\ProfilesPrivacy;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;

/**
 * Member profiles in a Symfony application: the profile and its parts in Doctrine, each shown to the audience its
 * member chooses; the fields the application declares; the directory; links verified by `rel="me"`.
 *
 * ```yaml
 * phil_profiles:
 *     fields:
 *         city: { type: line, max_length: 80, filterable: true }
 *         website: { type: url, default_audience: public }
 *     user_blocks: Phil\UserBlocks\UserBlocks
 *     link_verification: { enabled: true }
 * ```
 */
final class PhilProfilesBundle extends AbstractBundle
{
    private const string NAME = '/^[a-z][a-z0-9_]{0,63}$/D';

    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string EXPORTER_TAG = 'phil_privacy.exporter';

    public const string ERASER_TAG = 'phil_privacy.eraser';

    #[Override]
    protected string $extensionAlias = 'phil_profiles';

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
                    ->info('Where the profiles are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->integerNode('name_history')
                    ->info('The names a member left that the history keeps for the moderators.')
                    ->min(1)
                    ->max(Identifier::MAX_PAGE)
                    ->defaultValue(Profiles::NAME_HISTORY)
                ->end()
                ->arrayNode('fields')
                    ->info('The fields every profile offers, by name, in the order of the page.')
                    ->useAttributeAsKey('name')
                    ->validate()->ifTrue(static fn (array $fields): bool => \count($fields) > FieldDefinitions::MAX_FIELDS)->thenInvalid(\sprintf('An application declares %d fields at most.', FieldDefinitions::MAX_FIELDS))->end()
                    ->validate()->ifTrue(static fn (array $fields): bool => [] !== array_filter(array_keys($fields), static fn (int|string $name): bool => 1 !== preg_match(self::NAME, (string) $name)))->thenInvalid('A field name is a lowercase letter then up to 63 lowercase letters, digits or "_".')->end()
                    ->arrayPrototype()
                        ->children()
                            ->enumNode('type')
                                ->info('What the field holds: "line", "text", "url" or "choice".')
                                ->values(array_map(static fn (FieldType $type): string => $type->value, FieldType::cases()))
                                ->defaultValue(FieldType::Line->value)
                            ->end()
                            ->integerNode('max_length')
                                ->info('The longest value: characters for a line, bytes for a text.')
                                ->min(1)
                                ->max(Identifier::MAX_BIO_LENGTH)
                                ->defaultValue(120)
                            ->end()
                            ->arrayNode('choices')
                                ->info('The values of a choice.')
                                ->scalarPrototype()->end()
                            ->end()
                            ->booleanNode('filterable')
                                ->info('Whether the directory filters on the field; a line or a choice only.')
                                ->defaultFalse()
                            ->end()
                            ->enumNode('default_audience')
                                ->info('Who sees a value its member gives no audience: "public", "members" or "only_me".')
                                ->values(array_map(static fn (Audience $audience): string => $audience->value, Audience::cases()))
                                ->defaultValue(Audience::Members->value)
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('access')
                    ->info('The service, a ProfileAccessInterface, that keeps a profile from a viewer beyond its audience.')
                    ->defaultNull()
                ->end()
                ->scalarNode('user_blocks')
                    ->info('The service, a Phil\UserBlocks\UserBlocks, whose blocks keep a profile from the members blocked; read when "access" is null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('link_verification')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('checker')
                            ->info("The service, a LinkCheckerInterface, that checks the linked pages; Symfony's HTTP client, kept off private networks, when null.")
                            ->defaultNull()
                        ->end()
                        ->scalarNode('http_client')
                            ->info('The HTTP client the default checker wraps.')
                            ->cannotBeEmpty()
                            ->defaultValue('http_client')
                        ->end()
                        ->scalarNode('user_agent')
                            ->info('The User-Agent of the fetches.')
                            ->cannotBeEmpty()
                            ->defaultValue(HttpLinkChecker::USER_AGENT)
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilProfilesBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\ProfilesBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, entity_manager: string, name_history: int, fields: array<string, array{type: string, max_length: int, choices: list<string>, filterable: bool, default_audience: string}>, access: ?string, user_blocks: ?string, link_verification: array{enabled: bool, checker: ?string, http_client: string, user_agent: string}} $config */
        $builder->setParameter('phil_profiles.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryProfileRepository::class);
            $services->alias(ProfileRepositoryInterface::class, InMemoryProfileRepository::class)->public();
        } else {
            $services->set(DoctrineProfileRepository::class)->args([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']))]);
            $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
            $services->alias(ProfileRepositoryInterface::class, DoctrineProfileRepository::class)->public();
        }

        if (null !== $config['access']) {
            $services->alias(ProfileAccessInterface::class, $config['access'])->public();
        } elseif (null !== $config['user_blocks']) {
            $services->set(UserBlocksProfileAccess::class)->args([new Reference($config['user_blocks'])]);
            $services->alias(ProfileAccessInterface::class, UserBlocksProfileAccess::class)->public();
        } else {
            $services->set(OpenProfileAccess::class);
            $services->alias(ProfileAccessInterface::class, OpenProfileAccess::class)->public();
        }

        $fields = [];

        foreach ($config['fields'] as $name => $field) {
            $fields[] = new Definition(FieldDefinition::class, [
                $name,
                FieldType::from($field['type']),
                $field['max_length'],
                $field['choices'],
                $field['filterable'],
                Audience::from($field['default_audience']),
            ]);
        }

        $clock = new Reference('phil_profiles.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $repository = new Reference(ProfileRepositoryInterface::class);
        $definitions = new Reference(FieldDefinitions::class);

        $services->set('phil_profiles.clock', Clock::class)->factory(Clock::get(...));
        $services->set(FieldDefinitions::class)->args([$fields])->public();
        $services->set(Profiles::class)
            ->args([$repository, $definitions, $clock, $events, $config['name_history']])
            ->public();
        $services->set(ProfilePages::class)
            ->args([$repository, $definitions, new Reference(ProfileAccessInterface::class)])
            ->public();

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(ProfilesPrivacy::class)->args([new Reference(Profiles::class)])->tag(self::EXPORTER_TAG)->tag(self::ERASER_TAG);
        }

        $verification = $config['link_verification'];

        if (!$verification['enabled']) {
            return;
        }

        if (null !== $verification['checker']) {
            $services->alias(LinkCheckerInterface::class, $verification['checker'])->public();
        } else {
            $services->set('phil_profiles.http_client', NoPrivateNetworkHttpClient::class)->args([new Reference($verification['http_client'])]);
            $services->set(HttpLinkChecker::class)->args([new Reference('phil_profiles.http_client'), $verification['user_agent']]);
            $services->alias(LinkCheckerInterface::class, HttpLinkChecker::class)->public();
        }

        $services->set(LinkVerifier::class)
            ->args([$repository, new Reference(LinkCheckerInterface::class), $clock, $events])
            ->public();
    }
}
