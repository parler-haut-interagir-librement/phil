<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\DependencyInjection;

use Doctrine\DBAL\Connection;
use Phil\AccessLinks\TokenHasher;
use Phil\Audio\Contract\MetadataReader;
use Phil\IpAnonymizer\ForgottenSalt;
use Phil\IpAnonymizer\KeyedHash;
use Phil\PodcastBundle\Application\Contract\AudioStorage;
use Phil\PodcastBundle\Application\Contract\CrawlerDetector;
use Phil\PodcastBundle\Application\Contract\PodcastUrls;
use Phil\PodcastBundle\Application\Contract\RemoteFiles;
use Phil\PodcastBundle\Application\Contract\SubscriberAccess;
use Phil\PodcastBundle\Application\Contract\SubscriberStanding;
use Phil\PodcastBundle\Application\Downloads;
use Phil\PodcastBundle\Application\EpisodeAudio;
use Phil\PodcastBundle\Application\EpisodeGate;
use Phil\PodcastBundle\Application\Episodes;
use Phil\PodcastBundle\Application\EpisodeTexts;
use Phil\PodcastBundle\Application\FeedCheck;
use Phil\PodcastBundle\Application\Import\FeedReader;
use Phil\PodcastBundle\Application\Import\PodcastImport;
use Phil\PodcastBundle\Application\PodcastFeed;
use Phil\PodcastBundle\Application\PodcastPages;
use Phil\PodcastBundle\Application\Podcasts;
use Phil\PodcastBundle\Application\PrivateFeeds;
use Phil\PodcastBundle\Domain\Contract\DownloadLog;
use Phil\PodcastBundle\Domain\Contract\EpisodeRepository;
use Phil\PodcastBundle\Domain\Contract\PodcastRepository;
use Phil\PodcastBundle\Domain\Contract\PrivateFeedRepository;
use Phil\PodcastBundle\Infrastructure\Audio\FilesystemAudioStorage;
use Phil\PodcastBundle\Infrastructure\Cache\CachedSalts;
use Phil\PodcastBundle\Infrastructure\Console\CheckCommand;
use Phil\PodcastBundle\Infrastructure\Console\ImportCommand;
use Phil\PodcastBundle\Infrastructure\Console\PurgeCommand;
use Phil\PodcastBundle\Infrastructure\Doctrine\DbalDownloadLog;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrineEpisodeRepository;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrinePodcastRepository;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrinePrivateFeedRepository;
use Phil\PodcastBundle\Infrastructure\Http\EpisodeFileController;
use Phil\PodcastBundle\Infrastructure\Http\FeedController;
use Phil\PodcastBundle\Infrastructure\Http\PodcastPageController;
use Phil\PodcastBundle\Infrastructure\Http\RoutedPodcastUrls;
use Phil\PodcastBundle\Infrastructure\Http\SafeRemoteFiles;
use Phil\PodcastBundle\Infrastructure\Http\UserAgentCrawlers;
use Phil\PodcastBundle\Infrastructure\Privacy\PodcastPrivacy;
use Phil\PodcastBundle\Infrastructure\Security\VotersAccess;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Twig\Environment;

/**
 * Registers the services of the bundle from its configuration.
 *
 * @internal
 *
 * @phpstan-type Config array{enabled: bool, entity_manager: string, layout: string, per_page: int, feed: array{items: int, max_age: int}, audio: array{directory: string, max_bytes: int}, subscribers: ?string, private_feeds: array{keys: list<string>, standing: ?string}, downloads: array{enabled: bool, cache: string, crawlers: ?string}}
 */
final class PodcastServices
{
    public const string SALTS = 'phil_podcast.salts';

    public const string ANONYMIZER = 'phil_podcast.ip_anonymizer';

    public const string HTTP_CLIENT = 'phil_podcast.http_client';

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        self::storage($container, $config);
        self::ports($container, $config);
        self::privateFeeds($container, $config);
        self::privacy($container);
        self::downloads($container, $config);
        self::application($container, $config);
        self::import($container, $config);
        self::controllers($container, $config);
    }

    /**
     * @param Config $config
     */
    private static function storage(ContainerBuilder $container, array $config): void
    {
        $entityManager = new Reference('doctrine.orm.'.$config['entity_manager'].'_entity_manager');

        foreach ([PodcastRepository::class => DoctrinePodcastRepository::class, EpisodeRepository::class => DoctrineEpisodeRepository::class, PrivateFeedRepository::class => DoctrinePrivateFeedRepository::class] as $port => $repository) {
            $container->register($repository, $repository)->setArguments([$entityManager]);
            $container->setAlias($port, $repository)->setPublic(true);
        }

        $container->register(DbalDownloadLog::class, DbalDownloadLog::class)
            ->setArguments([new Definition(Connection::class)->setFactory([$entityManager, 'getConnection'])]);
        $container->setAlias(DownloadLog::class, DbalDownloadLog::class);
        $container->register(FilesystemAudioStorage::class, FilesystemAudioStorage::class)->setArguments([$config['audio']['directory']]);
        $container->setAlias(AudioStorage::class, FilesystemAudioStorage::class);
        $container->register(RoutedPodcastUrls::class, RoutedPodcastUrls::class)->setArguments([new Reference('router')]);
        $container->setAlias(PodcastUrls::class, RoutedPodcastUrls::class);
    }

    /**
     * @param Config $config
     */
    private static function ports(ContainerBuilder $container, array $config): void
    {
        $access = $config['subscribers'];

        if (null === $access && interface_exists(AuthorizationCheckerInterface::class)) {
            $container->register(VotersAccess::class, VotersAccess::class)->setArguments([self::optional('security.authorization_checker')]);
            $access = VotersAccess::class;
        }

        $container->register(UserAgentCrawlers::class, UserAgentCrawlers::class);
        $chosen = [
            SubscriberAccess::class => $access,
            SubscriberStanding::class => $config['private_feeds']['standing'],
            CrawlerDetector::class => $config['downloads']['crawlers'] ?? UserAgentCrawlers::class,
        ];

        foreach (array_filter($chosen, is_string(...)) as $port => $service) {
            $container->setAlias($port, $service);
        }
    }

    /**
     * @param Config $config
     */
    private static function privateFeeds(ContainerBuilder $container, array $config): void
    {
        if ([] === $config['private_feeds']['keys']) {
            return;
        }

        $container->register(PrivateFeeds::class, PrivateFeeds::class)
            ->setArguments([
                ...self::references(PrivateFeedRepository::class, PodcastRepository::class),
                new Definition(TokenHasher::class, $config['private_feeds']['keys']),
                ...self::references(PodcastUrls::class, 'clock'),
                self::optional(SubscriberStanding::class),
                self::optional('event_dispatcher'),
            ])
            ->setPublic(true);
    }

    /**
     * Registered without a key too: the feeds issued before the keys were dropped are still in the table.
     */
    private static function privacy(ContainerBuilder $container): void
    {
        if (interface_exists(PersonalDataExporter::class)) {
            $container->register(PodcastPrivacy::class, PodcastPrivacy::class)
                ->setArguments([new Reference(PrivateFeedRepository::class), self::optional('event_dispatcher')])
                ->setAutoconfigured(true);
        }
    }

    /**
     * @param Config $config
     */
    private static function downloads(ContainerBuilder $container, array $config): void
    {
        if ($config['downloads']['enabled'] && interface_exists(CacheInterface::class)) {
            $container->register(CachedSalts::class, CachedSalts::class)->setArguments(self::references($config['downloads']['cache']));
            $container->register(self::SALTS, ForgottenSalt::class)->setArguments(self::references(CachedSalts::class, 'clock'));
            $container->register(self::ANONYMIZER, KeyedHash::class)->setArguments(self::references(self::SALTS));
        }

        $container->register(Downloads::class, Downloads::class)
            ->setArguments([
                ...self::references(DownloadLog::class, 'clock'),
                self::optional(self::ANONYMIZER),
                new Reference(CrawlerDetector::class),
                self::optional('logger'),
            ])
            ->setPublic(true);

        if (class_exists(Command::class)) {
            $container->register(PurgeCommand::class, PurgeCommand::class)
                ->setArguments(self::references(Downloads::class))
                ->addTag('console.command', ['command' => PurgeCommand::NAME, 'description' => 'Deletes the listener digests of the days that ended; the download counts stay']);
        }
    }

    /**
     * @param Config $config
     */
    private static function application(ContainerBuilder $container, array $config): void
    {
        $services = [
            Podcasts::class => self::references(PodcastRepository::class, Episodes::class, PodcastUrls::class, 'clock'),
            Episodes::class => [...self::references(EpisodeRepository::class, PodcastRepository::class, AudioStorage::class, DownloadLog::class, 'clock'), self::optional('event_dispatcher')],
            EpisodeAudio::class => [...self::references(EpisodeRepository::class, AudioStorage::class, 'clock'), self::optional(MetadataReader::class), $config['audio']['max_bytes']],
            EpisodeTexts::class => self::references(EpisodeRepository::class),
            EpisodeGate::class => [...self::references(PodcastRepository::class, EpisodeRepository::class, 'clock'), self::optional(SubscriberAccess::class), self::optional(PrivateFeeds::class)],
            PodcastFeed::class => [...self::references(EpisodeGate::class, EpisodeRepository::class, PodcastUrls::class), $config['feed']['items']],
            FeedCheck::class => self::references(PodcastFeed::class),
            PodcastPages::class => [...self::references(EpisodeGate::class, PodcastUrls::class), $config['per_page']],
        ];

        foreach ($services as $service => $arguments) {
            $container->register($service, $service)->setArguments($arguments)->setPublic(true);
        }

        if (class_exists(Command::class)) {
            $container->register(CheckCommand::class, CheckCommand::class)
                ->setArguments(self::references(PodcastRepository::class, FeedCheck::class))
                ->addTag('console.command', ['command' => CheckCommand::NAME, 'description' => 'Checks the public feed of a podcast before it goes to the directories']);
        }
    }

    /**
     * @param Config $config
     */
    private static function import(ContainerBuilder $container, array $config): void
    {
        $container->register(self::HTTP_CLIENT, SafeHttpClient::class)
            ->setArguments([self::optional('http_client'), new Definition(Limits::class)->setFactory([SafeRemoteFiles::class, 'limits'])])
            ->addTag('kernel.reset', ['method' => 'reset']);
        $container->register(SafeRemoteFiles::class, SafeRemoteFiles::class)->setArguments(self::references(self::HTTP_CLIENT));
        $container->setAlias(RemoteFiles::class, SafeRemoteFiles::class);
        $container->register(PodcastImport::class, PodcastImport::class)
            ->setArguments([
                ...self::references(RemoteFiles::class, PodcastRepository::class, EpisodeRepository::class, EpisodeAudio::class, EpisodeTexts::class, 'clock'),
                $config['audio']['max_bytes'],
                new Definition(FeedReader::class),
            ])
            ->setPublic(true);

        if (class_exists(Command::class)) {
            $container->register(ImportCommand::class, ImportCommand::class)
                ->setArguments(self::references(PodcastImport::class))
                ->addTag('console.command', ['command' => ImportCommand::NAME, 'description' => 'Imports a podcast from its feed on another host, each episode with its guid']);
        }
    }

    /**
     * @param Config $config
     */
    private static function controllers(ContainerBuilder $container, array $config): void
    {
        $controllers = [
            FeedController::class => [...self::references(EpisodeGate::class, PodcastFeed::class), $config['feed']['max_age']],
            EpisodeFileController::class => [...self::references(EpisodeGate::class, AudioStorage::class, Downloads::class), $config['feed']['max_age']],
        ];

        if (class_exists(Environment::class)) {
            $controllers[PodcastPageController::class] = [...self::references(PodcastPages::class, 'twig'), $config['layout']];
        }

        foreach ($controllers as $controller => $arguments) {
            $container->register($controller, $controller)->setArguments($arguments)->addTag('controller.service_arguments')->setPublic(true);
        }
    }

    /**
     * @return array<Reference>
     */
    private static function references(string ...$ids): array
    {
        return array_map(static fn (string $id): Reference => new Reference($id), $ids);
    }

    private static function optional(string $id): Reference
    {
        return new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }
}
