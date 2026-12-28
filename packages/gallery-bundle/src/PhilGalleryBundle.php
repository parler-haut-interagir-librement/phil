<?php

declare(strict_types=1);

namespace Phil\GalleryBundle;

use Override;
use Phil\CalendarBundle\Domain\Repository\AttendanceRepository;
use Phil\GalleryBundle\Application\Contract\GalleryPolicy;
use Phil\GalleryBundle\Application\Contributions;
use Phil\GalleryBundle\Application\Galleries;
use Phil\GalleryBundle\Application\GalleryDesk;
use Phil\GalleryBundle\Application\GalleryMaintenance;
use Phil\GalleryBundle\Application\GalleryPages;
use Phil\GalleryBundle\Domain\Repository\GalleryRepository;
use Phil\GalleryBundle\Infrastructure\Calendar\CalendarEventParticipants;
use Phil\GalleryBundle\Infrastructure\DependencyInjection\OptionalIntegrationsPass;
use Phil\GalleryBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\GalleryBundle\Infrastructure\Doctrine\DoctrineGalleryRepository;
use Phil\GalleryBundle\Infrastructure\Memory\InMemoryGalleryRepository;
use Phil\GalleryBundle\Infrastructure\Moderation\GalleryModerationTarget;
use Phil\GalleryBundle\Infrastructure\Moderation\ModeratedContributions;
use Phil\GalleryBundle\Infrastructure\Policy\ConfiguredGalleryPolicy;
use Phil\GalleryBundle\Infrastructure\Privacy\GalleryPrivacy;
use Phil\GalleryBundle\Infrastructure\Taxonomy\TaxonomyPhotoTerms;
use Phil\GalleryBundle\Infrastructure\Twig\GalleryExtension;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use Phil\ModerationBundle\Application\Submissions;
use Phil\ModerationBundle\Infrastructure\DependencyInjection\ModerationServices;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\TaxonomyBundle\Domain\Repository\TaxonomyRepository;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Photo galleries over phil/media-bundle: albums, smart albums gathered by tag, category and date, albums of an event
 * of phil/calendar-bundle, who sees each album and who adds to it, contributions held for approval or by
 * phil/moderation-bundle, share links, and the images of the `Gallery` recipe of phil/ux-kit-bundle.
 *
 * ```yaml
 * phil_gallery:
 *     editors: [photo-team]
 *     max_photos: 2000
 * ```
 */
final class PhilGalleryBundle extends AbstractBundle
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string EXPORTER_TAG = 'phil_privacy.exporter';

    public const string ERASER_TAG = 'phil_privacy.eraser';

    /** The integration each service of another bundle brings, removed when that service is missing. */
    public const array INTEGRATIONS = [
        AttendanceRepository::class => CalendarEventParticipants::class,
        TaxonomyRepository::class => TaxonomyPhotoTerms::class,
        Submissions::class => ModeratedContributions::class,
        MediaExtension::class => GalleryExtension::class,
    ];

    #[Override]
    protected string $extensionAlias = 'phil_gallery';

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
                    ->info('Where albums and photos are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('policy')
                    ->info('The service, a GalleryPolicy, that decides who creates, sees and edits albums; when null, the editors below.')
                    ->defaultNull()
                ->end()
                ->arrayNode('editors')
                    ->info('The members who create and edit every album when no policy is named.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->booleanNode('members_create_albums')
                    ->info('Lets every member create albums, which they then edit, when no policy is named.')
                    ->defaultFalse()
                ->end()
                ->integerNode('max_photos')
                    ->info('The most photos an album holds, contributions waiting included.')
                    ->min(1)
                    ->max(GalleryDesk::MAX_PHOTOS)
                    ->defaultValue(2_000)
                ->end()
                ->integerNode('max_pending')
                    ->info('The most contributions of one member waiting in one album.')
                    ->min(1)
                    ->defaultValue(20)
                ->end()
                ->scalarNode('participants')
                    ->info('The service, an EventParticipants, that says who took part in an event; when null, the attendances of phil/calendar-bundle when it is enabled.')
                    ->defaultNull()
                ->end()
                ->scalarNode('calendar_member_kind')
                    ->info('The kind of the calendar members the gallery members are, for the attendances of phil/calendar-bundle.')
                    ->cannotBeEmpty()
                    ->defaultValue('member')
                ->end()
                ->booleanNode('moderation')
                    ->info('Hands each contribution to phil/moderation-bundle when it is enabled, and its photos to the moderation queue.')
                    ->defaultTrue()
                ->end()
                ->scalarNode('stand_in')
                    ->info('The member the albums of an erased account are given to.')
                    ->cannotBeEmpty()
                    ->defaultValue(GalleryMaintenance::STAND_IN)
                ->end()
            ->end();
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new OptionalIntegrationsPass(self::INTEGRATIONS));
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilGalleryBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\GalleryBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, entity_manager: string, policy: ?string, editors: list<string>, members_create_albums: bool, max_photos: int<1, max>, max_pending: int<1, max>, participants: ?string, calendar_member_kind: string, moderation: bool, stand_in: string} $config */
        $builder->setParameter('phil_gallery.enabled', $config['enabled']);

        $services = $container->services();
        // The tables stay mapped when the bundle is off or keeps its rows in memory: a migration written then would
        // take the collation of the keys back.
        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

        if (!$config['enabled']) {
            return;
        }

        if ('memory' === $config['store']) {
            $services->set(InMemoryGalleryRepository::class);
            $services->alias(GalleryRepository::class, InMemoryGalleryRepository::class)->public();
        } else {
            $services->set(DoctrineGalleryRepository::class)->args([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']))]);
            $services->alias(GalleryRepository::class, DoctrineGalleryRepository::class)->public();
        }

        if (null === $config['policy']) {
            $services->set(ConfiguredGalleryPolicy::class)->args([$config['editors'], $config['members_create_albums']]);
            $services->alias(GalleryPolicy::class, ConfiguredGalleryPolicy::class)->public();
        } else {
            $services->alias(GalleryPolicy::class, $config['policy'])->public();
        }

        $participants = $config['participants'];

        if (null === $participants && interface_exists(AttendanceRepository::class)) {
            $services->set(CalendarEventParticipants::class)->args([new Reference(AttendanceRepository::class), $config['calendar_member_kind']]);
            $participants = CalendarEventParticipants::class;
        }

        $terms = null;

        if (interface_exists(TaxonomyRepository::class)) {
            $services->set(TaxonomyPhotoTerms::class)->args([new Reference(TaxonomyRepository::class)]);
            $terms = new Reference(TaxonomyPhotoTerms::class, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        }

        $desk = new Reference(GalleryDesk::class);
        $screen = null;

        if ($config['moderation'] && class_exists(Submissions::class)) {
            $services->set(ModeratedContributions::class)->args([new Reference(Submissions::class)]);
            $services->set(GalleryModerationTarget::class)->args([$desk])->tag(ModerationServices::TARGET_TAG);
            $screen = new Reference(ModeratedContributions::class, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        }

        $services->set('phil_gallery.clock', Clock::class)->factory(Clock::get(...));
        $services->set(GalleryDesk::class)->args([
            new Reference(GalleryRepository::class),
            new Reference(GalleryPolicy::class),
            new Reference(MediaRepository::class),
            new Reference('phil_gallery.clock'),
            $config['max_photos'],
        ]);
        $services->set(Galleries::class)->args([$desk, $terms])->public();
        $services->set(GalleryPages::class)->args([$desk, $terms])->public();
        $services->set(Contributions::class)->args([
            $desk,
            null === $participants ? null : new Reference($participants, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            $screen,
            $config['max_pending'],
        ])->public();
        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(GalleryPrivacy::class)->args([new Reference(GalleryMaintenance::class)])->tag(self::EXPORTER_TAG)->tag(self::ERASER_TAG);
        }

        $services->set(GalleryMaintenance::class)->args([$desk, $config['stand_in']])->public();

        $services->set(GalleryExtension::class)
            ->args([new Reference(MediaExtension::class)])
            ->tag('twig.attribute_extension');
    }
}
