<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit;

use Phil\ClassifiedsBundle\Application\AdBoard;
use Phil\ClassifiedsBundle\Application\AdPhotos;
use Phil\ClassifiedsBundle\Application\AdResponses;
use Phil\ClassifiedsBundle\Application\AdRules;
use Phil\ClassifiedsBundle\Application\Ads;
use Phil\ClassifiedsBundle\Application\AdSchema;
use Phil\ClassifiedsBundle\Application\AdUpkeep;
use Phil\ClassifiedsBundle\Application\Contract\HandoverEvents;
use Phil\ClassifiedsBundle\Application\Contract\PhotoStore;
use Phil\ClassifiedsBundle\Application\Contract\SuspendedMembers;
use Phil\ClassifiedsBundle\ClassifiedsServices;
use Phil\ClassifiedsBundle\Domain\Category\Categories;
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
use Phil\ClassifiedsBundle\PhilClassifiedsBundle;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\Community;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\PhotosInMemory;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\Contract\MemberAges;
use Phil\Listings\KindPolicy;
use Phil\Listings\ListingKind;
use Phil\Listings\Moderation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Throwable;

#[CoversClass(PhilClassifiedsBundle::class)]
#[CoversClass(ClassifiedsServices::class)]
final class PhilClassifiedsBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_classifieds', $this->extension()->getAlias());
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load(['enabled' => false]);

        self::assertFalse($container->getParameter('phil_classifieds.enabled'));
        self::assertSame(['service_container'], array_keys($container->getDefinitions()));
        self::assertTrue($this->load([])->getParameter('phil_classifieds.enabled'));
    }

    public function testTheServicesByDefault(): void
    {
        $container = $this->load([]);
        $public = array_keys(array_filter($container->getDefinitions(), static fn (Definition $definition): bool => $definition->isPublic()));

        self::assertEqualsCanonicalizing(['service_container', Ads::class, AdBoard::class, AdPhotos::class, AdResponses::class, AdUpkeep::class, AdSchema::class, Categories::class, MeetingPlaces::class], $public);

        foreach ([
            AdRepository::class => [DoctrineAdRepository::class, true],
            AdResponseRepository::class => [DoctrineAdResponseRepository::class, true],
            PhotoStore::class => [MediaPhotoStore::class, false],
        ] as $port => [$adapter, $isPublic]) {
            self::assertSame([$adapter, $isPublic], [(string) $container->getAlias($port), $container->getAlias($port)->isPublic()]);
        }

        self::assertFalse($container->has(HandoverEvents::class));
        self::assertFalse($container->has(SuspendedMembers::class));
        self::assertFalse($container->has(AdsPrivacy::class));
        self::assertSame(['classifieds', 'original'], \array_slice($container->getDefinition(MediaPhotoStore::class)->getArguments(), 3));
        self::assertSame([['event' => 'loadClassMetadata']], $container->getDefinition(BinaryKeysListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([[new Reference(AdUpkeep::class)], [new Reference(AdUpkeep::class)]], [$container->getDefinition(SweepCommand::class)->getArguments(), $container->getDefinition(PurgeCommand::class)->getArguments()]);
        self::assertEquals([new Reference(Categories::class), new Reference(MeetingPlaces::class), new Reference(PhotoStore::class), new Reference('translator')], $container->getDefinition(ClassifiedsExtension::class)->getArguments());
        self::assertTrue($container->getDefinition(SweepCommand::class)->hasTag('console.command'));
        self::assertTrue($container->getDefinition(PurgeCommand::class)->hasTag('console.command'));
        self::assertTrue($container->getDefinition(ClassifiedsExtension::class)->hasTag('twig.attribute_extension'));
        self::assertTrue($container->getDefinition(ClassifiedsExtension::class)->hasTag('twig.runtime'));
    }

    public function testTheOptionalPackagesBringTheirServices(): void
    {
        $container = $this->load([], ['PhilCalendarBundle' => 'x', 'PhilPrivacyBundle' => 'x']);

        self::assertSame([CalendarHandoverEvents::class, true], [(string) $container->getAlias(HandoverEvents::class), $container->getAlias(HandoverEvents::class)->isPublic()]);
        self::assertCount(2, $container->getDefinition(CalendarHandoverEvents::class)->getArguments());
        self::assertEquals([new Reference(AdRepository::class), new Reference(AdResponseRepository::class), new Reference(AdUpkeep::class), new Reference('phil_classifieds.kind')], $container->getDefinition(AdsPrivacy::class)->getArguments());
        self::assertSame(['phil_privacy.exporter', 'phil_privacy.eraser'], array_keys($container->getDefinition(AdsPrivacy::class)->getTags()));
    }

    /**
     * The services the container builds do what those built by hand do.
     */
    public function testTheContainerGivesWorkingServices(): void
    {
        $world = new World();
        $container = $this->load(['categories' => ['games' => ['minimum_age' => 13]], 'meeting_places' => ['library' => ['address' => '1 Main Street']]]);
        $this->compile($container, $world);
        $ads = $container->get(Ads::class);
        $board = $container->get(AdBoard::class);
        $responses = $container->get(AdResponses::class);
        self::assertInstanceOf(Ads::class, $ads);
        self::assertInstanceOf(AdBoard::class, $board);
        self::assertInstanceOf(AdResponses::class, $responses);
        $ads->draft(World::id('ad-1'), World::member('ada'), World::content(fields: [], places: ['library']));
        $ad = $ads->submit(World::id('ad-1'), World::member('ada'));

        self::assertSame(['ad-1'], World::ids($board->search($board->read(['category' => 'games']))->ads));
        self::assertSame('age_unknown', $responses->refusal($ad, World::member('bob'))?->value);
        self::assertInstanceOf(AdUpkeep::class, $container->get(AdUpkeep::class));
        self::assertInstanceOf(AdPhotos::class, $container->get(AdPhotos::class));
        self::assertInstanceOf(AdSchema::class, $container->get(AdSchema::class));
    }

    public function testTheOptionsReachTheServices(): void
    {
        $container = $this->load([
            'kind' => 'swap-meet', 'lifetime_days' => 20, 'reminder_days' => 2, 'extension_days' => 10, 'max_extensions' => 1, 'edit_hours' => 0, 'moderation' => 'before_publication',
            'reports_to_hide' => 5, 'minimum_age' => 14, 'max_open_responses' => 7, 'closed_days' => 3, 'retention_days' => 91, 'currencies' => ['USD', 'CAD'],
            'photos' => ['max' => 2, 'max_bytes' => 500, 'collection' => 'ads', 'format' => 'thumb'],
        ]);

        self::assertSame(['USD', 'CAD'], $container->getDefinition(AdRules::class)->getArgument(1));
        self::assertSame(['USD', 'CAD'], $container->getDefinition(AdBoard::class)->getArgument(6));
        self::assertSame('USD', $container->getDefinition(AdSchema::class)->getArgument(1));
        self::assertSame(3, $container->getDefinition(Ads::class)->getArgument(6));
        self::assertSame(91, $container->getDefinition(AdUpkeep::class)->getArgument(5));
        self::assertSame([2, 500], \array_slice($container->getDefinition(AdPhotos::class)->getArguments(), 4));
        self::assertSame(['ads', 'thumb'], \array_slice($container->getDefinition(MediaPhotoStore::class)->getArguments(), 3));

        $this->compile($container, new World());
        self::assertEquals(
            KindPolicy::of(ListingKind::of('swap-meet'), 20, 2, 10, 1, Moderation::BeforePublication, 5, 14, true, 7, null),
            $container->get('test.policy'),
        );
    }

    public function testThePolicyByDefault(): void
    {
        $container = $this->load([]);
        $this->compile($container, new World());

        self::assertEquals(KindPolicy::of(ListingKind::of('classifieds'), 30, 3, 30, 3, Moderation::AfterPublication, 3, null, true, 50, 24), $container->get('test.policy'));
        self::assertSame([7, 365, [8, 10_485_760], ['CAD']], [
            $container->getDefinition(Ads::class)->getArgument(6), $container->getDefinition(AdUpkeep::class)->getArgument(5),
            \array_slice($container->getDefinition(AdPhotos::class)->getArguments(), 4), $container->getDefinition(AdBoard::class)->getArgument(6),
        ]);
    }

    public function testTheTwoServicesOfTheApplicationAreAskedFor(): void
    {
        foreach ([BlockList::class, MemberAges::class] as $missing) {
            $container = $this->load([]);

            try {
                $this->compile($container, new World(), $missing);
                self::fail('The container was built without '.$missing);
            } catch (ServiceNotFoundException $notFound) {
                self::assertStringContainsString($missing, $notFound->getMessage());
            }
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('accepted')]
    public function testAnOptionAtItsBounds(array $config): void
    {
        self::assertTrue($this->load($config)->has(Ads::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function accepted(): iterable
    {
        foreach ([
            'lifetime_days' => [4, 365], 'reminder_days' => [0, 29], 'extension_days' => [1, 365], 'max_extensions' => [0, 52], 'edit_hours' => [0, 1, 8760],
            'reports_to_hide' => [1, 100], 'minimum_age' => [0, 120, null], 'max_open_responses' => [1, 10_000], 'closed_days' => [0, 90], 'retention_days' => [91, 3650],
        ] as $option => $values) {
            foreach ($values as $value) {
                yield $option.' at '.json_encode($value) => [[$option => $value]];
            }
        }

        foreach (['max' => [0, 24], 'max_bytes' => [1, 52_428_800]] as $option => $values) {
            foreach ($values as $value) {
                yield 'photos.'.$option.' at '.$value => [['photos' => [$option => $value]]];
            }
        }

        yield 'the ages of a category' => [['categories' => ['a' => ['minimum_age' => 0], 'b' => ['minimum_age' => 120]]]];

        yield 'keys with a hyphen, and choices made of digits' => [['categories' => ['for-kids' => ['fields' => ['shoe-size' => ['type' => 'choice', 'choices' => [38 => '38', 'x-large' => 'XL']]]]], 'meeting_places' => ['main-library' => ['address' => 'A']]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refused')]
    public function testAMistakeStopsTheBuilding(array $config, string $said): void
    {
        try {
            $this->load($config);
        } catch (Throwable $throwable) {
            self::assertStringContainsString($said, $throwable->getMessage());

            return;
        }

        self::fail('The configuration was accepted.');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        foreach ([
            'lifetime_days' => [0, 366], 'extension_days' => [0, 366], 'max_extensions' => [-1, 53], 'reports_to_hide' => [0, 101], 'minimum_age' => [-1, 121], 'max_open_responses' => [0, 10_001],
        ] as $option => $values) {
            foreach ($values as $value) {
                yield $option.' at '.$value => [[$option => $value], (string) $value];
            }
        }

        yield 'a reminder as long as the ad' => [['reminder_days' => 30], 'reminder'];

        foreach (['edit_hours' => [-1, 8761], 'closed_days' => [-1, 91], 'retention_days' => [90, 3651]] as $option => $values) {
            foreach ($values as $value) {
                yield $option.' at '.$value => [[$option => $value], (string) $value];
            }
        }

        foreach (['max' => [-1, 25], 'max_bytes' => [0, 52_428_801]] as $option => $values) {
            foreach ($values as $value) {
                yield 'photos.'.$option.' at '.$value => [['photos' => [$option => $value]], 'phil_classifieds.photos.'.$option];
            }
        }

        yield 'less than no edit' => [['edit_hours' => -1], 'phil_classifieds.edit_hours'];

        yield 'a collection that is no key' => [['photos' => ['collection' => 'Petites annonces']], 'Petites annonces'];

        yield 'no collection' => [['photos' => ['collection' => '']], 'phil_classifieds.photos.collection'];

        yield 'no format' => [['photos' => ['format' => '']], 'phil_classifieds.photos.format'];

        yield 'no kind' => [['kind' => ''], 'phil_classifieds.kind'];

        yield 'no currency' => [['currencies' => []], 'phil_classifieds.currencies'];

        yield 'a currency that does not exist' => [['currencies' => ['CAD', 'ZZZ']], 'ZZZ'];

        yield 'a currency that is no text' => [['currencies' => [38]], 'phil_classifieds.currencies'];

        yield 'a way to moderate that does not exist' => [['moderation' => 'never'], 'phil_classifieds.moderation'];

        yield 'a category for no one' => [['categories' => ['games' => ['minimum_age' => 121]]], 'games'];

        yield 'a label that is no text' => [['categories' => ['games' => ['label' => 38]]], 'phil_classifieds.categories.games.label'];

        yield 'a field without type' => [['categories' => ['games' => ['fields' => ['size' => []]]]], 'phil_classifieds.categories.games.fields.size'];

        yield 'a field of an unknown type' => [['categories' => ['games' => ['fields' => ['size' => ['type' => 'text']]]]], 'phil_classifieds.categories.games.fields.size.type'];

        yield 'the label of a choice that is no text' => [['categories' => ['games' => ['fields' => ['size' => ['type' => 'choice', 'choices' => [38 => 38]]]]]], 'phil_classifieds.categories.games.fields.size.choices.38'];

        yield 'a notice without a list' => [['categories' => ['toys' => ['notice' => ['text' => 'Beware']]]], 'toys'];

        yield 'a link that is no text' => [['categories' => ['toys' => ['notice' => ['links' => ['en' => 1]]]]], 'phil_classifieds.categories.toys.notice.links.en'];

        yield 'a place without address' => [['meeting_places' => ['library' => []]], 'phil_classifieds.meeting_places.library'];

        yield 'a place with an empty address' => [['meeting_places' => ['library' => ['address' => '']]], 'phil_classifieds.meeting_places.library.address'];

        yield 'an address that is no text' => [['meeting_places' => ['library' => ['address' => 495]]], 'phil_classifieds.meeting_places.library.address'];

        yield 'a note that is no text' => [['meeting_places' => ['library' => ['address' => 'A', 'note' => 24]]], 'phil_classifieds.meeting_places.library.note'];

        yield 'a link that is not https' => [['meeting_places' => ['library' => ['address' => 'A', 'link' => 'http://a.example/']]], 'library'];
    }

    public function testTheCategoriesAndThePlacesOfTheConfiguration(): void
    {
        $container = $this->load([
            'categories' => [
                'for-kids' => ['label' => 'Toys', 'notice' => ['links' => ['fr-ca' => 'https://a.example/'], 'text' => 'Beware']],
                'helmets' => ['notice' => ['links' => 'https://b.example/']],
                'games' => ['fields' => ['condition' => ['type' => 'choice', 'label' => 'Condition', 'required' => true, 'multiple' => true, 'choices' => ['like-new' => 'Like new']], 'player-count' => ['type' => 'number', 'min' => 1, 'max' => 8], 'complete' => ['type' => 'flag']]],
            ],
            'meeting_places' => ['main-library' => ['address' => '1 Main Street'], 'station' => ['label' => 'Station', 'address' => '2 Main Street', 'neutral_zone' => true, 'note' => 'Open', 'link' => 'https://a.example/']],
        ]);
        $field = ['label' => null, 'required' => false, 'multiple' => false, 'choices' => [], 'min' => null, 'max' => null];

        self::assertEquals([
            'for-kids' => ['label' => 'Toys', 'minimum_age' => null, 'fields' => [], 'notice' => ['links' => ['fr-ca' => 'https://a.example/'], 'text' => 'Beware']],
            'helmets' => ['label' => null, 'minimum_age' => null, 'fields' => [], 'notice' => ['links' => ['default' => 'https://b.example/'], 'text' => null]],
            'games' => ['label' => null, 'minimum_age' => null, 'fields' => [
                'condition' => ['type' => 'choice', 'label' => 'Condition', 'required' => true, 'multiple' => true, 'choices' => ['like-new' => 'Like new']] + $field,
                'player-count' => ['type' => 'number', 'min' => 1, 'max' => 8] + $field,
                'complete' => ['type' => 'flag'] + $field,
            ], 'notice' => ['links' => [], 'text' => null]],
        ], $container->getDefinition(Categories::class)->getArgument(0));
        self::assertEquals([
            'main-library' => ['label' => null, 'address' => '1 Main Street', 'neutral_zone' => false, 'note' => null, 'link' => null],
            'station' => ['label' => 'Station', 'address' => '2 Main Street', 'neutral_zone' => true, 'note' => 'Open', 'link' => 'https://a.example/'],
        ], $container->getDefinition(MeetingPlaces::class)->getArgument(0));
    }

    public function testTheEntitiesAreMappedOnceDoctrineIsThere(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $container = new ContainerBuilder();
        $extension->prepend($container);
        self::assertSame([], $container->getExtensionConfig('doctrine'));

        $doctrine = self::createStub(ExtensionInterface::class);
        $doctrine->method('getAlias')->willReturn('doctrine');
        $container->registerExtension($doctrine);
        $extension->prepend($container);
        $directory = \dirname(__DIR__, 2).'/src/Domain/Model';

        self::assertSame(
            [['orm' => ['mappings' => ['PhilClassifiedsBundle' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => $directory, 'prefix' => 'Phil\ClassifiedsBundle\Domain\Model']]]]],
            $container->getExtensionConfig('doctrine'),
        );
    }

    /**
     * @param array<string, mixed>  $config
     * @param array<string, string> $bundles
     */
    private function load(array $config, array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load([$config], $container);

        return $container;
    }

    /**
     * Gives the container what an application has, but for the service left out.
     */
    private function compile(ContainerBuilder $container, World $world, string $without = ''): void
    {
        foreach ([
            'doctrine.orm.entity_manager' => $world->entityManager,
            'clock' => new MockClock(World::NOW),
            'event_dispatcher' => new RecordingDispatcher(),
            BlockList::class => new Community(),
            MemberAges::class => new Community(),
        ] as $id => $service) {
            if ($id !== $without) {
                $container->register($id, $service::class)->setSynthetic(true)->setPublic(true);
                $container->set($id, $service);
            }
        }

        $container->register(PhotoStore::class, PhotosInMemory::class);
        $container->removeDefinition(MediaPhotoStore::class);
        $container->removeDefinition(ClassifiedsExtension::class);
        $container->setAlias('test.policy', 'phil_classifieds.policy')->setPublic(true);
        $container->compile(true);
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilClassifiedsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
