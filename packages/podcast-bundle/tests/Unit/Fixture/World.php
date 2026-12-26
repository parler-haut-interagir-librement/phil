<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\AccessLinks\TokenHasher;
use Phil\Audio\AudioFormat;
use Phil\Audio\Contract\MetadataReader;
use Phil\PodcastBundle\Application\Contract\SubscriberAccess;
use Phil\PodcastBundle\Application\Contract\SubscriberStanding;
use Phil\PodcastBundle\Application\EpisodeAudio;
use Phil\PodcastBundle\Application\EpisodeGate;
use Phil\PodcastBundle\Application\Episodes;
use Phil\PodcastBundle\Application\EpisodeTexts;
use Phil\PodcastBundle\Application\Import\PodcastImport;
use Phil\PodcastBundle\Application\PodcastFeed;
use Phil\PodcastBundle\Application\PodcastPages;
use Phil\PodcastBundle\Application\Podcasts;
use Phil\PodcastBundle\Application\PrivateFeeds;
use Phil\PodcastBundle\Domain\Enum\Audience;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Phil\PodcastBundle\Infrastructure\Audio\FilesystemAudioStorage;
use Phil\PodcastBundle\Infrastructure\Doctrine\DbalDownloadLog;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrineEpisodeRepository;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrinePodcastRepository;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrinePrivateFeedRepository;
use Phil\PodcastBundle\Infrastructure\Http\RoutedPodcastUrls;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The services of the bundle on SQLite in memory, or on the connection given, on 20 March 2027 at noon. The audio files
 * go to a directory of their own, which `leave()` deletes.
 */
final class World
{
    public const string NOW = '2027-03-20 12:00:00 UTC';

    public const string KEY = 'a key of the private feeds, long enough';

    public readonly MockClock $clock;

    public readonly EntityManager $entityManager;

    public readonly string $directory;

    public readonly DoctrinePodcastRepository $podcastRows;

    public readonly DoctrineEpisodeRepository $episodeRows;

    public readonly DoctrinePrivateFeedRepository $feedRows;

    public readonly DbalDownloadLog $log;

    public readonly FilesystemAudioStorage $storage;

    public readonly RecordingDispatcher $dispatcher;

    public readonly RoutedPodcastUrls $urls;

    public readonly Episodes $episodes;

    public readonly Podcasts $podcasts;

    public readonly EpisodeAudio $audio;

    public readonly EpisodeTexts $texts;

    public readonly PrivateFeeds $feeds;

    public readonly EpisodeGate $gate;

    public readonly PodcastFeed $feed;

    public readonly PodcastPages $pages;

    public readonly Files $files;

    public readonly PodcastImport $import;

    /** Whether who visits is a subscriber. */
    public bool $subscriber = false;

    /** @var list<string> the subscribers whose subscription ended */
    public array $ended = [];

    public function __construct(?Connection $connection = null, bool $create = true, ?MetadataReader $metadata = null, int $maxBytes = 524_288_000, int $perPage = 20, int $items = 500, bool $told = true)
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager($connection ?? DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);

        if ($create) {
            $tool = new SchemaTool($this->entityManager);
            $tables = $this->entityManager->getMetadataFactory()->getAllMetadata();
            $tool->dropSchema($tables);
            $tool->createSchema($tables);
        }

        $this->clock = new MockClock(self::NOW);
        $this->directory = sys_get_temp_dir().'/phil-podcast-bundle-test/'.bin2hex(random_bytes(8));
        $this->podcastRows = new DoctrinePodcastRepository($this->entityManager);
        $this->episodeRows = new DoctrineEpisodeRepository($this->entityManager);
        $this->feedRows = new DoctrinePrivateFeedRepository($this->entityManager);
        $this->log = new DbalDownloadLog($this->entityManager->getConnection());
        $this->storage = new FilesystemAudioStorage($this->directory.'/audio');
        $this->dispatcher = new RecordingDispatcher();
        $this->urls = Urls::routed();
        $dispatcher = $told ? $this->dispatcher : null;
        $this->episodes = new Episodes($this->episodeRows, $this->podcastRows, $this->storage, $this->log, $this->clock, $dispatcher);
        $this->podcasts = new Podcasts($this->podcastRows, $this->episodes, $this->urls, $this->clock);
        $this->audio = new EpisodeAudio($this->episodeRows, $this->storage, $this->clock, $metadata, $maxBytes);
        $this->texts = new EpisodeTexts($this->episodeRows);
        $this->feeds = $this->privateFeeds(new TokenHasher(self::KEY), $told);
        $this->gate = new EpisodeGate($this->podcastRows, $this->episodeRows, $this->clock, $this->access(), $this->feeds);
        $this->feed = new PodcastFeed($this->gate, $this->episodeRows, $this->urls, $items);
        $this->pages = new PodcastPages($this->gate, $this->urls, $perPage);
        $this->files = new Files();
        $this->import = new PodcastImport($this->files, $this->podcastRows, $this->episodeRows, $this->audio, $this->texts, $this->clock, $maxBytes);
    }

    public function leave(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function privateFeeds(TokenHasher $hasher, bool $told = true): PrivateFeeds
    {
        return new PrivateFeeds($this->feedRows, $this->podcastRows, $hasher, $this->urls, $this->clock, $this->standing(), $told ? $this->dispatcher : null);
    }

    public static function show(string $title = 'The Show', ShowType $type = ShowType::Episodic, string $language = 'en', bool $explicit = false): ShowDetails
    {
        return new ShowDetails($title, 'All about it.', $language, 'Ada', 'https://site.example/cover.jpg', [new Category('Leisure', 'Games')], $explicit, $type);
    }

    public function podcast(string $slug = 'show', ?ShowDetails $details = null): Podcast
    {
        return $this->podcasts->bySlug($slug) ?? $this->podcasts->create($slug, $details ?? self::show());
    }

    /**
     * A draft, with a linked audio of a minute and a half, or one kept here for the subscribers.
     */
    public function draft(string $slug = 'one', ?EpisodeDetails $details = null, string $show = 'show'): Episode
    {
        $details ??= new EpisodeDetails(ucfirst($slug));
        $episode = $this->episodes->add($this->podcast($show)->id, $slug, $details);

        return Audience::Subscribers === $details->audience
            ? $this->audio->keep($episode->id, $this->file(Audio::mp3()), 90_000)
            : $this->audio->link($episode->id, 'https://cdn.example/'.$slug.'.mp3', AudioFormat::Mp3, 1_440_000, 90_000);
    }

    /**
     * An episode published at an instant, now when null.
     */
    public function published(string $slug = 'one', ?EpisodeDetails $details = null, ?string $at = null, string $show = 'show'): Episode
    {
        return $this->episodes->publish($this->draft($slug, $details, $show)->id, null === $at ? null : new DateTimeImmutable($at));
    }

    /**
     * An episode for the subscribers, published now.
     */
    public function reserved(string $slug = 'secret'): Episode
    {
        return $this->published($slug, new EpisodeDetails(ucfirst($slug), audience: Audience::Subscribers));
    }

    /**
     * The token of the private feed just issued to a subscriber.
     */
    public function token(string $subscriber = 'ada', string $show = 'show'): string
    {
        $url = $this->feeds->issue($this->podcast($show)->id, $subscriber)->url;

        return basename(\dirname($url));
    }

    /**
     * The path of a local file of this content.
     */
    public function file(string $content): string
    {
        $files = new Filesystem();
        $files->mkdir($this->directory);

        $path = $files->tempnam($this->directory, 'file');
        $files->dumpFile($path, $content);

        return $path;
    }

    /**
     * The audio files kept, by their path under the directory.
     *
     * @return list<string>
     */
    public function kept(): array
    {
        $paths = glob($this->directory.'/audio/*/*');

        return array_map(fn (string $path): string => substr($path, \strlen($this->directory.'/audio/')), false === $paths ? [] : $paths);
    }

    /**
     * How many rows a table holds.
     */
    public function rows(string $table): int
    {
        $count = $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table);

        return is_numeric($count) ? (int) $count : -1;
    }

    /**
     * Runs something while the entity manager holds nothing, so that every entity comes from the database.
     *
     * @template T
     *
     * @param Closure(): T $read
     *
     * @return T
     */
    public function afresh(Closure $read): mixed
    {
        $this->entityManager->clear();

        return $read();
    }

    private function access(): SubscriberAccess
    {
        return new readonly class(fn (): bool => $this->subscriber) implements SubscriberAccess {
            /** @param Closure(): bool $answer */
            public function __construct(private Closure $answer)
            {
            }

            public function isSubscriber(Podcast $podcast): bool
            {
                return ($this->answer)();
            }
        };
    }

    private function standing(): SubscriberStanding
    {
        return new readonly class(fn (string $subscriber): bool => !\in_array($subscriber, $this->ended, true)) implements SubscriberStanding {
            /** @param Closure(string): bool $answer */
            public function __construct(private Closure $answer)
            {
            }

            public function isActive(Podcast $podcast, string $subscriber): bool
            {
                return ($this->answer)($subscriber);
            }
        };
    }
}
