<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle;

use Override;
use Phil\RateLimit\RateLimitGuard;
use Phil\SpeakersBundle\Infrastructure\DependencyInjection\OptionalServicesPass;
use Phil\SpeakersBundle\Infrastructure\DependencyInjection\SpeakersServices;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The speakers of an event without an account: a profile and a biography kept from one event to the next, their
 * availability and what they have in common, and a space opened by a personal link where they change their talk, add
 * their slides, read the feedback and write to their attendees.
 *
 * ```yaml
 * phil_speakers:
 *     links:
 *         keys: ['%env(SPEAKERS_LINK_KEY)%']
 *         page: 'https://example.org/speakers/space'
 *     feedback:
 *         key: '%env(SPEAKERS_FEEDBACK_KEY)%'
 * ```
 */
final class PhilSpeakersBundle extends AbstractBundle
{
    /** An ISO 8601 duration in its designator form, longer than nothing. */
    private const string DURATION = '/^P(?=.*[1-9])(?:\d+Y)?(?:\d+M)?(?:\d+W)?(?:\d+D)?(?:T(?=\d)(?:\d+H)?(?:\d+M)?(?:\d+S)?)?$/D';

    #[Override]
    protected string $extensionAlias = 'phil_speakers';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables of the speakers.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables of the links; that of the entity manager.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('layout')
                    ->info('The template the pages extend, with the blocks "title" and "content".')
                    ->cannotBeEmpty()
                    ->defaultValue('@PhilSpeakers/layout.html.twig')
                ->end()
                ->arrayNode('links')
                    ->info('The personal links of the speakers; without a key, there is no space.')
                    ->addDefaultsIfNotSet()
                    ->validate()
                        ->ifTrue(static fn (mixed $links): bool => \is_array($links) && [] !== $links['keys'] && null === $links['page'])
                        ->thenInvalid('The links need "page", the absolute address of the route phil_speakers_space.')
                    ->end()
                    ->children()
                        ->arrayNode('keys')
                            ->info("The keys of the links' keyed hash, 32 bytes or more each: the first hashes, every key finds.")
                            ->scalarPrototype()->end()
                        ->end()
                        ->scalarNode('page')
                            ->info('The absolute address of the space, the route phil_speakers_space, without a fragment.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('parameter')
                            ->info('The query parameter that carries the token.')
                            ->defaultValue('token')
                        ->end()
                        ->scalarNode('lifetime')
                            ->info('How long a link opens after the event, an ISO 8601 duration.')
                            ->defaultValue('P90D')
                            ->validate()
                                ->ifTrue($this->isNoDuration(...))
                                ->thenInvalid('The lifetime of a link is an ISO 8601 duration, such as "P90D", longer than nothing; %s is not.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('slides')
                    ->info('The files of the slides.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('directory')
                            ->info('Where they are kept, outside the public directory.')
                            ->cannotBeEmpty()
                            ->defaultValue('%kernel.project_dir%/var/speakers/slides')
                        ->end()
                        ->integerNode('max_bytes')->info('The largest file, in bytes; PHP has its own limits.')->min(1048576)->max(1073741824)->defaultValue(52428800)->end()
                        ->integerNode('per_talk')->info('The most slides a talk has.')->min(1)->max(100)->defaultValue(10)->end()
                        ->scalarNode('inspector')->info('The service, a SlideInspector, that accepts a file before it is kept.')->defaultNull()->end()
                    ->end()
                ->end()
                ->arrayNode('feedback')
                    ->info('The feedback of the attendees; without a key, there is none.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('key')->info('The key that hides who gave each feedback, 32 bytes or more.')->defaultNull()->end()
                        ->scalarNode('window')
                            ->info('How long after a talk its feedback is taken, an ISO 8601 duration.')
                            ->defaultValue('P30D')
                            ->validate()
                                ->ifTrue($this->isNoDuration(...))
                                ->thenInvalid('The window of the feedback is an ISO 8601 duration, such as "P30D", longer than nothing; %s is not.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('rate_limit')
                    ->info('The limits of the public forms; they cannot be turned off.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('cache_pool')->info('A pool on a shared store: one local to each server is refused in the prod environment.')->cannotBeEmpty()->defaultValue('cache.app')->end()
                        ->booleanNode('single_server')->info('Accepts a pool local to the server in the prod environment, for an application on one server.')->defaultFalse()->end()
                        ->append($this->limit('feedback', 'The opinions one person sends.', 20, '10 minutes'))
                        ->append($this->limit('links', 'The personal links asked for from one network.', 30, '1 hour'))
                        ->append($this->limit('links_per_address', 'The personal links asked for one email address.', 3, '1 day'))
                    ->end()
                ->end()
                ->arrayNode('messages')
                    ->info('The messages of the speakers to their attendees.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('per_talk')->info('The most messages per talk; 0 for none.')->min(0)->max(100)->defaultValue(5)->end()
                    ->end()
                ->end()
                ->arrayNode('mailer')
                    ->info('The mails of the bundle.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('from')->info('Their sender, "Name <address>"; the headers of the Mailer when null.')->defaultNull()->end()
                    ->end()
                ->end()
                ->scalarNode('attendees')
                    ->info('The service, an AttendeeDirectory, that knows who registered to a talk.')
                    ->defaultNull()
                ->end()
                ->scalarNode('attendee_identity')
                    ->info('The service, an AttendeeIdentity, that says who gives feedback; the user signed in when null.')
                    ->defaultNull()
                ->end()
                ->scalarNode('member_profiles')
                    ->info('The service, a MemberProfiles, that gives the public profile of an account; the one of phil/profiles-bundle when null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('privacy')
                    ->info('The export and the erasure through phil/privacy-bundle.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('account_kind')->info('The kind of the references of the accounts the data subjects are.')->cannotBeEmpty()->defaultValue('user')->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        // Priority 1: before the MessengerPass of symfony/messenger, which wires the handlers this pass may remove.
        $container->addCompilerPass(new OptionalServicesPass(), priority: 1);
        $container->addCompilerPass(new RateLimitGuard());
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('doctrine')) {
            return;
        }

        $manager = 'default';

        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            $named = \is_array($config) ? $config['entity_manager'] ?? null : null;
            $manager = \is_string($named) && '' !== $named ? $named : $manager;
        }

        $mappings = ['mappings' => ['PhilSpeakersBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\SpeakersBundle\Domain\Model',
        ]]];

        $builder->prependExtensionConfig('doctrine', ['orm' => 'default' === $manager ? $mappings : ['entity_managers' => [$manager => $mappings]]]);
    }

    private function limit(string $name, string $info, int $limit, string $interval): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition($name);
        $node
            ->info($info)
            ->addDefaultsIfNotSet()
            ->children()
                ->integerNode('limit')->min(1)->defaultValue($limit)->end()
                ->scalarNode('interval')->info('A sliding window, such as "10 minutes".')->cannotBeEmpty()->defaultValue($interval)->end()
            ->end();

        return $node;
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, entity_manager: string, connection: string, layout: string, links: array{keys: list<string>, page: ?string, parameter: string, lifetime: string}, slides: array{directory: string, max_bytes: int, per_talk: int, inspector: ?string}, feedback: array{key: ?string, window: string}, rate_limit: array{cache_pool: string, single_server: bool, feedback: array{limit: int, interval: string}, links: array{limit: int, interval: string}, links_per_address: array{limit: int, interval: string}}, messages: array{per_talk: int}, mailer: array{from: ?string}, attendees: ?string, attendee_identity: ?string, member_profiles: ?string, privacy: array{account_kind: string}} $config */
        $builder->setParameter('phil_speakers.enabled', $config['enabled']);

        if ($config['enabled']) {
            SpeakersServices::register($builder, $config);
        }
    }

    private function isNoDuration(mixed $duration): bool
    {
        return !\is_string($duration) || 1 !== preg_match(self::DURATION, $duration);
    }
}
