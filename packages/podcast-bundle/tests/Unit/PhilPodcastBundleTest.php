<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit;

use Phil\Audio\AudioMetadata;
use Phil\Audio\Contract\MetadataReader;
use Phil\PodcastBundle\Application\Contract\CrawlerDetector;
use Phil\PodcastBundle\Application\Contract\SubscriberAccess;
use Phil\PodcastBundle\Application\Contract\SubscriberStanding;
use Phil\PodcastBundle\Application\Downloads;
use Phil\PodcastBundle\Application\EpisodeAudio;
use Phil\PodcastBundle\Application\EpisodeGate;
use Phil\PodcastBundle\Application\Episodes;
use Phil\PodcastBundle\Application\EpisodeTexts;
use Phil\PodcastBundle\Application\FeedCheck;
use Phil\PodcastBundle\Application\Import\PodcastImport;
use Phil\PodcastBundle\Application\PodcastFeed;
use Phil\PodcastBundle\Application\PodcastPages;
use Phil\PodcastBundle\Application\Podcasts;
use Phil\PodcastBundle\Application\PrivateFeeds;
use Phil\PodcastBundle\Domain\Contract\EpisodeRepository;
use Phil\PodcastBundle\Domain\Contract\PodcastRepository;
use Phil\PodcastBundle\Domain\Contract\PrivateFeedRepository;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Infrastructure\Cache\CachedSalts;
use Phil\PodcastBundle\Infrastructure\Console\CheckCommand;
use Phil\PodcastBundle\Infrastructure\Console\ImportCommand;
use Phil\PodcastBundle\Infrastructure\Console\PurgeCommand;
use Phil\PodcastBundle\Infrastructure\DependencyInjection\OptionalServicesPass;
use Phil\PodcastBundle\Infrastructure\DependencyInjection\PodcastServices;
use Phil\PodcastBundle\Infrastructure\Http\EpisodeFileController;
use Phil\PodcastBundle\Infrastructure\Http\FeedController;
use Phil\PodcastBundle\Infrastructure\Http\PodcastPageController;
use Phil\PodcastBundle\Infrastructure\Privacy\PodcastPrivacy;
use Phil\PodcastBundle\Infrastructure\Security\VotersAccess;
use Phil\PodcastBundle\PhilPodcastBundle;
use Phil\PodcastBundle\Tests\Unit\Fixture\Audio;
use Phil\PodcastBundle\Tests\Unit\Fixture\Urls;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use Phil\TimedText\ChapterFormat;
use Phil\UxKitBundle\Application\RecipeNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use stdClass;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The container the bundle builds, with the services of an application or without them.
 */
#[CoversClass(OptionalServicesPass::class)]
#[CoversClass(PhilPodcastBundle::class)]
#[CoversClass(PodcastServices::class)]
final class PhilPodcastBundleTest extends WorldTestCase
{
    /** What an application calls, or what the routes name. */
    private const array PUBLIC = [
        PodcastRepository::class, EpisodeRepository::class, PrivateFeedRepository::class, PrivateFeeds::class, Downloads::class, Podcasts::class, Episodes::class, EpisodeAudio::class,
        EpisodeTexts::class, EpisodeGate::class, PodcastFeed::class, FeedCheck::class, PodcastPages::class, PodcastImport::class, FeedController::class, EpisodeFileController::class, PodcastPageController::class,
    ];

    private const array ALL = ['twig' => true, 'translator' => true, 'components' => true, 'kit' => true, 'cache.app' => true, 'security.authorization_checker' => true, 'event_dispatcher' => true, 'logger' => true, 'http_client' => true, 'audio' => true];

    public function testTheDefaults(): void
    {
        self::assertSame([
            'enabled' => true,
            'entity_manager' => 'default',
            'layout' => '@PhilPodcast/layout.html.twig',
            'per_page' => 20,
            'feed' => ['items' => 500, 'max_age' => 300],
            'audio' => ['directory' => '%kernel.project_dir%/var/podcast/audio', 'max_bytes' => 524_288_000],
            'subscribers' => null,
            'private_feeds' => ['keys' => [], 'standing' => null],
            'downloads' => ['enabled' => true, 'cache' => 'cache.app', 'crawlers' => null],
        ], $this->process([]));
        self::assertSame('phil_podcast', $this->extension()->getAlias());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function bounds(): iterable
    {
        foreach (['per_page' => [1, 100], 'feed.items' => [1, 5000], 'feed.max_age' => [0, 86_400], 'audio.max_bytes' => [1_048_576, 4_294_967_296]] as $path => [$min, $max]) {
            foreach ([[$min - 1, false], [$min, true], [$max, true], [$max + 1, false]] as [$value, $accepted]) {
                $config = $value;

                foreach (array_reverse(explode('.', $path)) as $key) {
                    $config = [$key => $config];
                }

                yield $path.' '.$value => [$config, $accepted];
            }
        }

        foreach ([['layout' => ''], ['entity_manager' => ''], ['audio' => ['directory' => '']], ['downloads' => ['cache' => '']]] as $config) {
            yield 'empty '.array_key_first($config) => [$config, false];
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('bounds')]
    public function testTheBounds(array $config, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidConfigurationException::class);
        }

        self::assertNotSame([], $this->process($config));
    }

    public function testTheEntitiesAreMapped(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);
        self::assertSame([], $container->getExtensionConfig('doctrine'));

        $doctrine = self::createStub(ExtensionInterface::class);
        $doctrine->method('getAlias')->willReturn('doctrine');
        $container->registerExtension($doctrine);
        $extension->prepend($container);
        $config = $container->getExtensionConfig('doctrine');
        $directory = \dirname(__DIR__, 2).'/src/Domain/Model';
        self::assertSame([['orm' => ['mappings' => ['PhilPodcastBundle' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => $directory, 'prefix' => 'Phil\PodcastBundle\Domain\Model']]]]], $config);
    }

    public function testDisabledItRegistersNothing(): void
    {
        $container = $this->compile(['enabled' => false]);
        self::assertFalse($container->getParameter('phil_podcast.enabled'));
        self::assertSame([], array_filter($container->getServiceIds(), static fn (string $id): bool => str_contains($id, 'odcast')));
    }

    public function testEverythingIsThereInAWholeApplication(): void
    {
        $container = $this->compile(['private_feeds' => ['keys' => [World::KEY]]]);
        self::assertTrue($container->getParameter('phil_podcast.enabled'));

        foreach (self::PUBLIC as $id) {
            self::assertInstanceOf($id, $container->get($id));
        }

        foreach ([FeedController::class, EpisodeFileController::class, PodcastPageController::class] as $controller) {
            self::assertTrue($container->getDefinition($controller)->hasTag('controller.service_arguments'));
        }

        self::assertSame([
            CheckCommand::class => [['command' => 'phil:podcast:check', 'description' => 'Checks the public feed of a podcast before it goes to the directories']],
            ImportCommand::class => [['command' => 'phil:podcast:import', 'description' => 'Imports a podcast from its feed on another host, each episode with its guid']],
            PurgeCommand::class => [['command' => 'phil:podcast:purge', 'description' => 'Deletes the listener digests of the days that ended; the download counts stay']],
        ], $this->sorted($container->findTaggedServiceIds('console.command')));
        self::assertSame([['method' => 'reset']], $container->getDefinition(PodcastServices::HTTP_CLIENT)->getTag('kernel.reset'));
        self::assertTrue($container->getDefinition(PodcastPrivacy::class)->isAutoconfigured());
        self::assertInstanceOf(PodcastPrivacy::class, $container->get('test.'.PodcastPrivacy::class));
        $gate = $container->get(EpisodeGate::class);
        self::assertInstanceOf(EpisodeGate::class, $gate);
        self::assertTrue($gate->isSubscriber($this->world->podcast()), 'the voters of the application say so');
    }

    public function testTheOptionsReachTheServices(): void
    {
        $container = $this->compile(['entity_manager' => 'other', 'layout' => 'mine.html.twig', 'per_page' => 1, 'feed' => ['items' => 2, 'max_age' => 60], 'audio' => ['directory' => $this->world->directory.'/audio', 'max_bytes' => 1_048_576], 'private_feeds' => ['keys' => ['another key, as long as it must be', World::KEY]]]);

        foreach (['one', 'two', 'three'] as $slug) {
            $this->world->published($slug);
        }

        $token = $this->world->token();
        $controller = $container->get(FeedController::class);
        self::assertInstanceOf(FeedController::class, $controller);
        $feed = $controller(new Request(), 'show');
        self::assertSame([2, 'max-age=60, public'], [substr_count((string) $feed->getContent(), '<item>'), $feed->headers->get('Cache-Control')]);
        self::assertSame(200, $controller(new Request(), 'show', $token)->getStatusCode(), 'an older key still finds');
        $pages = $container->get(PodcastPageController::class);
        self::assertInstanceOf(PodcastPageController::class, $pages);
        self::assertSame('mine.html.twig 3', $pages->show(new Request(), 'show')->getContent());

        $audio = $container->get(EpisodeAudio::class);
        self::assertInstanceOf(EpisodeAudio::class, $audio);
        $id = $this->world->published('kept')->id;
        self::assertSame(61_000, $audio->keep($id, $this->world->file(Audio::mp3()))->audio()?->duration, 'read by phil/audio');
        self::assertCount(1, $this->world->kept());
        $this->world->texts->saveChapters($id, '{"version":"1.2.0","chapters":[{"startTime":0}]}', ChapterFormat::Json);
        $files = $container->get(EpisodeFileController::class);
        self::assertInstanceOf(EpisodeFileController::class, $files);
        self::assertSame('max-age=60, public', $files->chapters(new Request(), 'show', 'kept')->headers->get('Cache-Control'));
        self::assertRefused(Refusal::AudioSize, fn (): Episode => $audio->keep($id, $this->world->file(str_pad(Audio::mp3(), 1_048_577))), ['%max%' => 1]);
        $import = $container->get(PodcastImport::class);
        self::assertInstanceOf(PodcastImport::class, $import);
        self::assertSame(1_048_576, new ReflectionProperty($import, 'maxBytes')->getValue($import));
    }

    public function testTheServicesOfTheApplicationAnswer(): void
    {
        $access = new class implements SubscriberAccess {
            public function isSubscriber(Podcast $podcast): bool
            {
                return true;
            }
        };
        $standing = new class implements SubscriberStanding {
            public function isActive(Podcast $podcast, string $subscriber): bool
            {
                return false;
            }
        };
        $crawlers = new class implements CrawlerDetector {
            public function isCrawler(string $userAgent): bool
            {
                return 'mine' === $userAgent;
            }
        };
        $container = $this->compile(['subscribers' => 'app.access', 'private_feeds' => ['keys' => [World::KEY], 'standing' => 'app.standing'], 'downloads' => ['crawlers' => 'app.crawlers', 'cache' => 'app.pool']], services: ['app.access' => $access, 'app.standing' => $standing, 'app.crawlers' => $crawlers, 'app.pool' => new ArrayAdapter()]);
        $show = $this->world->podcast();
        $gate = $container->get(EpisodeGate::class);
        self::assertInstanceOf(EpisodeGate::class, $gate);
        self::assertTrue($gate->isSubscriber($show));
        self::assertNull($gate->podcastOf('show', $this->world->token()));
        self::assertFalse($container->has(VotersAccess::class));
        $downloads = $container->get(Downloads::class);
        self::assertInstanceOf(Downloads::class, $downloads);
        self::assertSame([false, true], array_map(fn (string $agent): bool => $downloads->record($this->world->published('e'.bin2hex(random_bytes(3))), 1_440_000, '203.0.113.7', $agent), ['mine', 'curl/8']));
    }

    public function testWithoutTheServicesOfAnApplicationTheRestStays(): void
    {
        $container = $this->compile([], []);

        foreach ([PodcastPageController::class, CachedSalts::class, PodcastServices::SALTS, PodcastServices::ANONYMIZER, PrivateFeeds::class] as $absent) {
            self::assertFalse($container->has($absent), $absent);
        }

        self::assertTrue($container->has(PodcastPrivacy::class), 'feeds issued under a key since dropped are still erased');
        $gate = $container->get(EpisodeGate::class);
        self::assertInstanceOf(EpisodeGate::class, $gate);
        self::assertFalse($gate->isSubscriber($this->world->podcast()));
        self::assertNull($gate->podcastOf('show', $this->world->token()));
        $downloads = $container->get(Downloads::class);
        self::assertInstanceOf(Downloads::class, $downloads);
        self::assertFalse($downloads->record($this->world->published(), 1_440_000, '203.0.113.7', 'Player'));
        $episodes = $container->get(Episodes::class);
        self::assertInstanceOf(Episodes::class, $episodes);
        self::assertTrue($episodes->remove($this->world->published('two')->id));
        self::assertInstanceOf(PodcastImport::class, $container->get(PodcastImport::class));
    }

    public function testThePagesAskForTwigTheTranslatorAndTheKit(): void
    {
        $all = ['twig' => true, 'translator' => true, 'components' => true, 'kit' => true];
        self::assertTrue($this->compile([], $all)->has(PodcastPageController::class));

        foreach (array_keys($all) as $missing) {
            self::assertFalse($this->compile([], array_diff_key($all, [$missing => true]))->has(PodcastPageController::class), $missing);
        }
    }

    public function testTheCountMayBeTurnedOff(): void
    {
        $container = $this->compile(['downloads' => ['enabled' => false]]);
        self::assertFalse($container->has(PodcastServices::ANONYMIZER));
        self::assertFalse($container->has(CachedSalts::class));
        $downloads = $container->get(Downloads::class);
        self::assertInstanceOf(Downloads::class, $downloads);
        self::assertFalse($downloads->record($this->world->published(), 1_440_000, '203.0.113.7', 'Player'));
        self::assertTrue($container->has(PurgeCommand::class), 'the digests kept before are still to delete');
    }

    /**
     * @param array<string, mixed>  $config
     * @param array<string, bool>   $given    which services the application has
     * @param array<string, object> $services more of them
     */
    private function compile(array $config, array $given = self::ALL, array $services = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', $this->world->directory);

        $bundle = new PhilPodcastBundle();
        $bundle->build($container);

        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        $extension->load([$config], $container);
        $entityManager = \is_string($config['entity_manager'] ?? null) ? $config['entity_manager'] : 'default';
        $checker = self::createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn(true);
        $reader = self::createStub(MetadataReader::class);
        $reader->method('read')->willReturn(new AudioMetadata(61_000, 'mp3'));
        $application = [
            'twig' => ['twig', new Environment(new ArrayLoader(['@PhilPodcast/show.html.twig' => '{{ layout }} {{ page.pages }}']))],
            'translator' => ['translator', new stdClass()],
            'components' => ['ux.twig_component.component_factory', new stdClass()],
            'kit' => [RecipeNames::class, new RecipeNames()],
            'cache.app' => ['cache.app', new ArrayAdapter()],
            'security.authorization_checker' => ['security.authorization_checker', $checker],
            'event_dispatcher' => ['event_dispatcher', $this->world->dispatcher],
            'logger' => ['logger', self::createStub(LoggerInterface::class)],
            'http_client' => ['http_client', new MockHttpClient(new MockResponse('abc'))],
            'audio' => [MetadataReader::class, $reader],
        ];
        $all = ['doctrine.orm.'.$entityManager.'_entity_manager' => $this->world->entityManager, 'clock' => $this->world->clock, 'router' => new ReflectionProperty(Urls::routed(), 'router')->getValue($this->world->urls), ...$services];

        foreach (array_intersect_key($application, $given) as [$id, $service]) {
            $all[$id] = $service;
        }

        $all = array_filter($all, is_object(...));

        foreach ($all as $id => $service) {
            $container->setDefinition($id, new Definition($service::class)->setSynthetic(true)->setPublic(true));
        }

        if ($container->hasDefinition(PodcastPrivacy::class)) {
            $container->setAlias('test.'.PodcastPrivacy::class, PodcastPrivacy::class)->setPublic(true);
        }

        $container->getCompilerPassConfig()->setRemovingPasses([]);
        $container->compile(true);

        foreach ($all as $id => $service) {
            $container->set($id, $service);
        }

        return $container;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<array-key, mixed>
     */
    private function process(array $config): array
    {
        $extension = $this->extension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertNotNull($configuration);

        return new Processor()->processConfiguration($configuration, [$config]);
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilPodcastBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    /**
     * @param array<string, mixed> $services
     *
     * @return array<string, mixed>
     */
    private function sorted(array $services): array
    {
        ksort($services);

        return $services;
    }
}
