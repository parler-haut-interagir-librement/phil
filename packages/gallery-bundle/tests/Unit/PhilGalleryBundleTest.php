<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit;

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
use Phil\GalleryBundle\PhilGalleryBundle;
use Phil\GalleryBundle\Tests\Fixture\DoctrineStub;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use Phil\ModerationBundle\Application\Submissions;
use Phil\ModerationBundle\Infrastructure\DependencyInjection\ModerationServices;
use Phil\TaxonomyBundle\Domain\Repository\TaxonomyRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilGalleryBundle::class)]
final class PhilGalleryBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_gallery.enabled'));
    }

    public function testThePrivacyPartIsRegisteredWithItsTags(): void
    {
        $privacy = $this->load([])->getDefinition(GalleryPrivacy::class);

        self::assertEquals([new Reference(GalleryMaintenance::class)], $privacy->getArguments());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $privacy->getTags());
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_gallery.enabled'));
        self::assertFalse($container->hasDefinition(Galleries::class));
        // The tables stay mapped: a migration must not take the collation of the keys back.
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_gallery', $this->extension()->getAlias());
    }

    public function testTheServicesByDefault(): void
    {
        $container = $this->load([]);

        self::assertSame(DoctrineGalleryRepository::class, (string) $container->getAlias(GalleryRepository::class));
        self::assertTrue($container->getAlias(GalleryRepository::class)->isPublic());
        self::assertEquals([new Reference('doctrine.orm.default_entity_manager')], $container->getDefinition(DoctrineGalleryRepository::class)->getArguments());
        self::assertSame(ConfiguredGalleryPolicy::class, (string) $container->getAlias(GalleryPolicy::class));
        self::assertTrue($container->getAlias(GalleryPolicy::class)->isPublic());
        self::assertSame([[], false], $container->getDefinition(ConfiguredGalleryPolicy::class)->getArguments());
        self::assertEquals([
            new Reference(GalleryRepository::class),
            new Reference(GalleryPolicy::class),
            new Reference(MediaRepository::class),
            new Reference('phil_gallery.clock'),
            2_000,
        ], $container->getDefinition(GalleryDesk::class)->getArguments());

        $terms = new Reference(TaxonomyPhotoTerms::class, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $desk = new Reference(GalleryDesk::class);

        self::assertEquals([$desk, $terms], $container->getDefinition(Galleries::class)->getArguments());
        self::assertEquals([$desk, $terms], $container->getDefinition(GalleryPages::class)->getArguments());
        self::assertEquals([
            $desk,
            new Reference(CalendarEventParticipants::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(ModeratedContributions::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            20,
        ], $container->getDefinition(Contributions::class)->getArguments());
        self::assertEquals([$desk, GalleryMaintenance::STAND_IN], $container->getDefinition(GalleryMaintenance::class)->getArguments());

        foreach ([Galleries::class, GalleryPages::class, Contributions::class, GalleryMaintenance::class] as $public) {
            self::assertTrue($container->getDefinition($public)->isPublic(), $public);
        }

        self::assertFalse($container->getDefinition(GalleryDesk::class)->isPublic());
        self::assertEquals([new Reference(AttendanceRepository::class), 'member'], $container->getDefinition(CalendarEventParticipants::class)->getArguments());
        self::assertEquals([new Reference(TaxonomyRepository::class)], $container->getDefinition(TaxonomyPhotoTerms::class)->getArguments());
        self::assertEquals([new Reference(Submissions::class)], $container->getDefinition(ModeratedContributions::class)->getArguments());
        self::assertEquals([$desk], $container->getDefinition(GalleryModerationTarget::class)->getArguments());
        self::assertTrue($container->getDefinition(GalleryModerationTarget::class)->hasTag(ModerationServices::TARGET_TAG));
        self::assertEquals([new Reference(MediaExtension::class)], $container->getDefinition(GalleryExtension::class)->getArguments());
        self::assertTrue($container->getDefinition(GalleryExtension::class)->hasTag('twig.attribute_extension'));
        self::assertInstanceOf(ClockInterface::class, $container->get('phil_gallery.clock'));
    }

    public function testTheConfiguredServices(): void
    {
        $container = $this->load([[
            'store' => 'memory',
            'entity_manager' => 'photos',
            'editors' => ['photo-team'],
            'members_create_albums' => true,
            'max_photos' => 500,
            'max_pending' => 5,
            'calendar_member_kind' => 'user',
            'stand_in' => 'archive',
        ]]);

        self::assertSame(InMemoryGalleryRepository::class, (string) $container->getAlias(GalleryRepository::class));
        self::assertFalse($container->hasDefinition(DoctrineGalleryRepository::class));
        self::assertTrue($container->hasDefinition(InMemoryGalleryRepository::class));
        self::assertSame([['photo-team'], true], $container->getDefinition(ConfiguredGalleryPolicy::class)->getArguments());
        self::assertSame(500, $container->getDefinition(GalleryDesk::class)->getArgument(4));
        self::assertSame(5, $container->getDefinition(Contributions::class)->getArgument(3));
        self::assertSame('user', $container->getDefinition(CalendarEventParticipants::class)->getArgument(1));
        self::assertSame('archive', $container->getDefinition(GalleryMaintenance::class)->getArgument(1));
    }

    public function testAnotherEntityManager(): void
    {
        self::assertEquals([new Reference('doctrine.orm.photos_entity_manager')], $this->load([['entity_manager' => 'photos']])->getDefinition(DoctrineGalleryRepository::class)->getArguments());
    }

    public function testTheApplicationsPolicyAndParticipants(): void
    {
        $container = $this->load([['policy' => 'app.gallery_policy', 'participants' => 'app.participants']]);

        self::assertSame('app.gallery_policy', (string) $container->getAlias(GalleryPolicy::class));
        self::assertTrue($container->getAlias(GalleryPolicy::class)->isPublic());
        self::assertFalse($container->hasDefinition(ConfiguredGalleryPolicy::class));
        self::assertFalse($container->hasDefinition(CalendarEventParticipants::class));
        self::assertEquals(new Reference('app.participants', ContainerInterface::NULL_ON_INVALID_REFERENCE), $container->getDefinition(Contributions::class)->getArgument(1));
    }

    public function testWithoutTheModeration(): void
    {
        $container = $this->load([['moderation' => false]]);

        self::assertFalse($container->hasDefinition(ModeratedContributions::class));
        self::assertFalse($container->hasDefinition(GalleryModerationTarget::class));
        self::assertNull($container->getDefinition(Contributions::class)->getArgument(2));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function outOfBounds(): iterable
    {
        yield 'no photo' => [['max_photos' => 0]];
        yield 'too many photos' => [['max_photos' => GalleryDesk::MAX_PHOTOS + 1]];
        yield 'nothing waiting' => [['max_pending' => 0]];
        yield 'another store' => [['store' => 'file']];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('outOfBounds')]
    public function testAConfigurationOutOfBounds(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheBounds(): void
    {
        self::assertSame(DoctrineGalleryRepository::class, (string) $this->load([['store' => 'doctrine']])->getAlias(GalleryRepository::class));
        self::assertSame(GalleryDesk::MAX_PHOTOS, $this->load([['max_photos' => GalleryDesk::MAX_PHOTOS]])->getDefinition(GalleryDesk::class)->getArgument(4));
        self::assertSame(1, $this->load([['max_photos' => 1, 'max_pending' => 1]])->getDefinition(Contributions::class)->getArgument(3));
    }

    public function testTheIntegrationsAreRemovedWhenTheirBundleIsMissing(): void
    {
        $container = new ContainerBuilder();
        new PhilGalleryBundle()->build($container);
        $passes = array_filter($container->getCompilerPassConfig()->getBeforeOptimizationPasses(), static fn (object $pass): bool => $pass instanceof OptionalIntegrationsPass);

        self::assertCount(1, $passes);
        self::assertSame([
            AttendanceRepository::class => CalendarEventParticipants::class,
            TaxonomyRepository::class => TaxonomyPhotoTerms::class,
            Submissions::class => ModeratedContributions::class,
            MediaExtension::class => GalleryExtension::class,
        ], PhilGalleryBundle::INTEGRATIONS);
    }

    public function testTheMappingIsPrependedToDoctrine(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new DoctrineStub());

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $extension->prepend($container);

        self::assertSame([['orm' => ['mappings' => ['PhilGalleryBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\GalleryBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testNothingIsPrependedWithoutDoctrine(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilGalleryBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
