<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle;

use Phil\CalendarBundle\Domain\Repository\EventRepository;
use Phil\ClassifiedsBundle\Application\AdBoard;
use Phil\ClassifiedsBundle\Application\AdChanges;
use Phil\ClassifiedsBundle\Application\AdPhotos;
use Phil\ClassifiedsBundle\Application\AdResponses;
use Phil\ClassifiedsBundle\Application\AdRules;
use Phil\ClassifiedsBundle\Application\Ads;
use Phil\ClassifiedsBundle\Application\AdSchema;
use Phil\ClassifiedsBundle\Application\AdUpkeep;
use Phil\ClassifiedsBundle\Application\Contract\HandoverEvents;
use Phil\ClassifiedsBundle\Application\Contract\PhotoStore;
use Phil\ClassifiedsBundle\Application\Contract\SuspendedMembers;
use Phil\ClassifiedsBundle\Domain\Category\Categories;
use Phil\ClassifiedsBundle\Domain\Category\CategoriesFactory;
use Phil\ClassifiedsBundle\Domain\Contract\AdRepository;
use Phil\ClassifiedsBundle\Domain\Contract\AdResponseRepository;
use Phil\ClassifiedsBundle\Domain\Place\MeetingPlaces;
use Phil\ClassifiedsBundle\Infrastructure\Console\PurgeCommand;
use Phil\ClassifiedsBundle\Infrastructure\Console\SweepCommand;
use Phil\ClassifiedsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ClassifiedsBundle\Infrastructure\Doctrine\DoctrineAdRepository;
use Phil\ClassifiedsBundle\Infrastructure\Doctrine\DoctrineAdResponseRepository;
use Phil\ClassifiedsBundle\Infrastructure\Twig\ClassifiedsExtension;
use Phil\ClassifiedsBundle\Integration\Calendar\CalendarHandoverEvents;
use Phil\ClassifiedsBundle\Integration\Media\MediaPhotoStore;
use Phil\ClassifiedsBundle\Integration\Privacy\AdsPrivacy;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\Contract\MemberAges;
use Phil\Listings\KindPolicies;
use Phil\Listings\KindPolicy;
use Phil\Listings\ListingKind;
use Phil\Listings\Moderation;
use Phil\Listings\Responder;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Model\MediaCollection;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use Phil\Money\Currency;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The services of the configuration. Each port of the bundle is an alias of its adapter, which an application replaces
 * by its own; `SuspendedMembers` has none here, nor has `HandoverEvents` without phil/calendar-bundle.
 *
 * @internal
 *
 * @phpstan-import-type CategoryConfig from CategoriesFactory
 * @phpstan-import-type PlaceConfig from MeetingPlaces
 *
 * @phpstan-type Config array{
 *     enabled: bool,
 *     kind: string,
 *     lifetime_days: int,
 *     reminder_days: int,
 *     extension_days: int,
 *     max_extensions: int,
 *     edit_hours: int,
 *     moderation: string,
 *     reports_to_hide: int,
 *     minimum_age: ?int,
 *     max_open_responses: int,
 *     closed_days: int,
 *     retention_days: int,
 *     photos: array{max: int, max_bytes: int, collection: string, format: string},
 *     currencies: non-empty-list<string>,
 *     categories: array<array-key, CategoryConfig>,
 *     meeting_places: array<array-key, PlaceConfig>,
 * }
 */
final class ClassifiedsServices
{
    private const string KIND = 'phil_classifieds.kind';

    private const string POLICY = 'phil_classifieds.policy';

    private const string POLICIES = 'phil_classifieds.policies';

    private const string RESPONDER = 'phil_classifieds.responder';

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ServicesConfigurator $services, array $config, bool $calendar, bool $privacy): void
    {
        self::rules($services, $config);

        $entityManager = new Reference('doctrine.orm.entity_manager');
        $services->set(DoctrineAdRepository::class)->args([$entityManager]);
        $services->alias(AdRepository::class, DoctrineAdRepository::class)->public();
        $services->set(DoctrineAdResponseRepository::class)->args([$entityManager]);
        $services->alias(AdResponseRepository::class, DoctrineAdResponseRepository::class)->public();
        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        $services->set(MediaPhotoStore::class)
            ->args([new Reference(MediaLibrary::class), new Reference(MediaRepository::class), new Reference(MediaExtension::class), $config['photos']['collection'], $config['photos']['format']]);
        $services->alias(PhotoStore::class, MediaPhotoStore::class);

        if ($calendar) {
            $services->set(CalendarHandoverEvents::class)->args([new Reference(EventRepository::class), new Reference('clock')]);
            $services->alias(HandoverEvents::class, CalendarHandoverEvents::class)->public();
        }

        self::application($services, $config);

        $services->set(SweepCommand::class)->args([new Reference(AdUpkeep::class)])->tag('console.command');
        $services->set(PurgeCommand::class)->args([new Reference(AdUpkeep::class)])->tag('console.command');
        $services->set(ClassifiedsExtension::class)
            ->args([new Reference(Categories::class), new Reference(MeetingPlaces::class), new Reference(PhotoStore::class), new Reference('translator')])
            ->tag('twig.attribute_extension')
            ->tag('twig.runtime');

        if ($privacy) {
            $services->set(AdsPrivacy::class)
                ->args([new Reference(AdRepository::class), new Reference(AdResponseRepository::class), new Reference(AdUpkeep::class), new Reference(self::KIND)])
                ->tag(PhilPrivacyBundle::EXPORTER_TAG)
                ->tag(PhilPrivacyBundle::ERASER_TAG);
        }
    }

    /**
     * Built once here, so that a bound out of range or a mistake in a category, a place or the key of the collection
     * fails the configuration, not a request; then by the container, which holds no object.
     *
     * @param Config $config
     */
    private static function rules(ServicesConfigurator $services, array $config): void
    {
        $policy = KindPolicy::of(
            ListingKind::of($config['kind']),
            $config['lifetime_days'],
            $config['reminder_days'],
            $config['extension_days'],
            $config['max_extensions'],
            Moderation::from($config['moderation']),
            $config['reports_to_hide'],
            $config['minimum_age'],
            true,
            $config['max_open_responses'],
            0 === $config['edit_hours'] ? null : $config['edit_hours'],
        );
        CategoriesFactory::create($config['categories']);
        MeetingPlaces::create($config['meeting_places']);
        array_map(Currency::of(...), $config['currencies']);
        MediaCollection::create($config['photos']['collection'], MediaPhotoStore::COLLECTION_NAME);

        $services->set(self::KIND, ListingKind::class)->factory([ListingKind::class, 'of'])->args([$policy->kind->value]);
        $services->set(self::POLICY, KindPolicy::class)
            ->factory([KindPolicy::class, 'of'])
            ->args([
                new Reference(self::KIND),
                $policy->lifetimeDays,
                $policy->reminderDays,
                $policy->extensionDays,
                $policy->maxExtensions,
                $policy->moderation,
                $policy->reportsToHide,
                $policy->minimumAge,
                $policy->acceptsResponses,
                $policy->maxOpenResponses,
                $policy->editHours,
            ]);
        $services->set(self::POLICIES, KindPolicies::class)->args([[new Reference(self::POLICY)]]);
        $services->set(self::RESPONDER, Responder::class)
            ->args([
                new Reference(self::POLICIES),
                new Reference(BlockList::class),
                new Reference(MemberAges::class),
                new Reference(AdResponseRepository::class),
                new Reference('clock'),
            ]);
        $services->set(Categories::class)
            ->factory(CategoriesFactory::create(...))
            ->args([$config['categories']])
            ->public();
        $services->set(MeetingPlaces::class)
            ->factory([MeetingPlaces::class, 'create'])
            ->args([$config['meeting_places']])
            ->public();
    }

    /**
     * @param Config $config
     */
    private static function application(ServicesConfigurator $services, array $config): void
    {
        $clock = new Reference('clock');
        $policy = new Reference(self::POLICY);
        $ads = new Reference(AdRepository::class);
        $responses = new Reference(AdResponseRepository::class);
        $changes = new Reference(AdChanges::class);
        $photos = new Reference(PhotoStore::class);
        $board = new Reference(AdBoard::class);
        $suspended = self::optional(SuspendedMembers::class);

        $services->set(AdRules::class)->args([new Reference(Categories::class), $config['currencies'], new Reference(MeetingPlaces::class), self::optional(HandoverEvents::class)]);
        $services->set(AdChanges::class)->args([$ads, $policy, $clock, self::optional('event_dispatcher')]);
        $services->set(Ads::class)->args([$ads, $responses, $changes, new Reference(AdRules::class), $policy, $clock, $config['closed_days']])->public();
        $services->set(AdBoard::class)
            ->args([$ads, $responses, new Reference(Categories::class), new Reference(self::KIND), new Reference(BlockList::class), $clock, $config['currencies'], $suspended])
            ->public();
        $services->set(AdPhotos::class)->args([$photos, $board, $changes, $policy, $config['photos']['max'], $config['photos']['max_bytes']])->public();
        $services->set(AdResponses::class)->args([$responses, $board, $changes, new Reference(self::RESPONDER), $suspended])->public();
        $services->set(AdUpkeep::class)->args([$ads, $changes, $photos, $policy, $clock, $config['retention_days']])->public();
        $services->set(AdSchema::class)->args([$clock, $config['currencies'][0]])->public();
    }

    private static function optional(string $service): Reference
    {
        return new Reference($service, ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }
}
