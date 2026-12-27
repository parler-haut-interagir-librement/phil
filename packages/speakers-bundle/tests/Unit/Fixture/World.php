<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use Phil\AccessLinks\AccessLinks;
use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\TokenHasher;
use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Application\AttendeeMessages;
use Phil\SpeakersBundle\Application\AvailabilityPlanner;
use Phil\SpeakersBundle\Application\Contract\AttendeeDirectory;
use Phil\SpeakersBundle\Application\Contract\MemberProfiles;
use Phil\SpeakersBundle\Application\Feedbacks;
use Phil\SpeakersBundle\Application\SpeakerEvents;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Application\SpeakerPages;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Application\SpeakerSpace;
use Phil\SpeakersBundle\Application\Talks;
use Phil\SpeakersBundle\Application\TalkSlides;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineFeedbackRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineMessageRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineParticipationRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerEventRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineTalkRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\InvitationSchemaListener;
use Phil\SpeakersBundle\Infrastructure\Storage\FilesystemSlideStorage;
use Phil\Url\Url;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The bundle wired by hand on a database, SQLite in memory by default, on 1 March 2027 at noon in UTC: the event
 * `spring` runs in Toronto from 10 April 2027, 9:00, to 11 April, 18:00.
 */
final readonly class World
{
    public const string KEY = '0123456789abcdef0123456789abcdef';

    public MockClock $clock;

    public EntityManagerInterface $entityManager;

    public Listeners $listeners;

    public Bus $bus;

    public Registrations $registrations;

    public DbalInvitationStore $invitations;

    public LinkFormat $format;

    public DoctrineSpeakerRepository $speakerRows;

    public DoctrineSpeakerEventRepository $eventRows;

    public DoctrineParticipationRepository $participationRows;

    public DoctrineTalkRepository $talkRows;

    public DoctrineFeedbackRepository $feedbackRows;

    public DoctrineMessageRepository $messageRows;

    public string $directory;

    public FilesystemSlideStorage $storage;

    public TalkSlides $slides;

    public SpeakerLinks $links;

    public Speakers $speakers;

    public SpeakerEvents $events;

    public Talks $talks;

    public AttendeeMessages $messages;

    public Feedbacks $feedback;

    public AvailabilityPlanner $planner;

    public SpeakerPages $pages;

    public SpeakerSpace $space;

    public function __construct(
        public Connection $connection,
        ?MemberProfiles $members = null,
        ?AttendeeDirectory $directory = null,
        ?EntityManagerInterface $entityManager = null,
        ?string $files = null,
    ) {
        $this->clock = new MockClock('2027-03-01 12:00:00', 'UTC');
        $this->listeners = new Listeners();
        $this->bus = new Bus();
        $this->registrations = new Registrations();
        $directory ??= $this->registrations;
        $this->entityManager = $entityManager ?? self::entityManager($connection);
        $this->invitations = new DbalInvitationStore($connection);
        $this->format = new LinkFormat(Url::fromString('https://example.org/speakers/space'), 'token');

        $this->speakerRows = new DoctrineSpeakerRepository($this->entityManager);
        $this->eventRows = new DoctrineSpeakerEventRepository($this->entityManager);
        $this->participationRows = new DoctrineParticipationRepository($this->entityManager);
        $this->talkRows = new DoctrineTalkRepository($this->entityManager);
        $this->feedbackRows = new DoctrineFeedbackRepository($this->entityManager);
        $this->messageRows = new DoctrineMessageRepository($this->entityManager);

        $this->directory = $files ?? sys_get_temp_dir().'/phil-speakers-test/'.bin2hex(random_bytes(8));
        $this->storage = new FilesystemSlideStorage($this->directory);
        $this->slides = new TalkSlides($this->talkRows, $this->storage, $this->clock, $this->listeners, perTalk: 3);
        $this->links = new SpeakerLinks(new AccessLinks($this->invitations, new TokenHasher(self::KEY), $this->format, $this->clock), $this->participationRows, $this->eventRows, $this->clock, $this->bus);
        $this->speakers = new Speakers($this->speakerRows, $this->participationRows, $this->talkRows, $this->messageRows, $this->clock, $this->listeners, $this->links, $members);
        $this->events = new SpeakerEvents($this->eventRows, $this->participationRows, $this->speakerRows, $this->talkRows, $this->clock, $this->slides, $this->listeners, $this->links);
        $this->talks = new Talks($this->talkRows, $this->eventRows, $this->participationRows, $this->slides, $this->listeners);
        $this->messages = new AttendeeMessages($this->messageRows, $this->clock, $directory, $this->bus, $this->listeners);
        $this->feedback = new Feedbacks($this->feedbackRows, $this->talkRows, $this->clock, self::KEY, $directory, $this->listeners);
        $this->planner = new AvailabilityPlanner($this->talkRows, $this->eventRows, $this->participationRows);
        $this->pages = new SpeakerPages($this->speakerRows, $this->eventRows, $this->participationRows, $this->talkRows);
        $this->space = new SpeakerSpace($this->links, $this->speakers, $this->events, $this->speakerRows, $this->talkRows, $this->slides, $this->feedbackRows, $this->messageRows, $this->messages, $this->clock, $directory, $this->listeners);
    }

    public static function inMemory(?MemberProfiles $members = null): self
    {
        $world = new self(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $members);
        $world->createSchema();

        return $world;
    }

    public static function entityManager(Connection $connection): EntityManagerInterface
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $entityManager = new EntityManager($connection, $configuration);
        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());
        $entityManager->getEventManager()->addEventListener('postGenerateSchema', new InvitationSchemaListener(new DbalInvitationStore($connection)));

        return $entityManager;
    }

    public function createSchema(): void
    {
        $this->dropSchema();
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
    }

    public function dropSchema(): void
    {
        new SchemaTool($this->entityManager)->dropSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
    }

    public function removeFiles(): void
    {
        new Filesystem()->remove($this->directory);
    }

    /**
     * The files of slides kept.
     *
     * @return list<string>
     */
    public function files(): array
    {
        $files = glob($this->directory.'/*/*');

        return false === $files ? [] : $files;
    }

    /**
     * How many rows these are: a table, and a condition if any.
     */
    public function count(string $rows): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM '.$rows);

        return is_numeric($count) ? (int) $count : throw new LogicException('No count.');
    }

    public static function moment(string $local, string $timezone = 'America/Toronto'): DateTimeImmutable
    {
        return new DateTimeImmutable($local, new DateTimeZone($timezone));
    }

    public static function span(string $from, string $until): Interval
    {
        return new Interval(self::moment($from), self::moment($until));
    }

    public static function windows(string ...$bounds): AvailabilityWindows
    {
        return new AvailabilityWindows(array_map(static fn (array $pair): Interval => self::span($pair[0], $pair[1] ?? ''), array_chunk(array_values($bounds), 2)));
    }

    /**
     * @return list<string> each span as `10 09:00-12:00`, the day given twice when it changes
     */
    public static function shown(AvailabilityWindows $windows): array
    {
        return array_map(static fn (Interval $one): string => $one->start->format('d H:i').'-'.$one->end->format($one->start->format('d') === $one->end->format('d') ? 'H:i' : 'd H:i'), $windows->intervals);
    }

    public function event(string $id = 'spring'): void
    {
        $this->events->save($id, 'Spring Days', 'America/Toronto', self::moment('2027-04-10 09:00'), self::moment('2027-04-11 18:00'));
    }

    /**
     * A speaker, invited to the events given.
     */
    public function speaker(string $name = 'Ana', string ...$events): Speaker
    {
        $speaker = $this->speakers->create(new SpeakerProfile($name), strtolower($name).'@example.org');

        foreach ($events as $event) {
            $this->events->invite($event, $speaker->id);
        }

        return $speaker;
    }

    /**
     * A talk of one hour on 10 April at 10:00, published.
     */
    public function talk(string ...$speakers): Talk
    {
        $talk = $this->talks->create('spring', 'Maps', null, array_values($speakers), 'session-1');
        $this->talks->schedule($talk->id, self::span('2027-04-10 10:00', '2027-04-10 11:00'), 'Room B');

        return $this->talks->publish($talk->id, true);
    }

    public function token(string $speaker, string $event = 'spring'): string
    {
        return $this->links->issue($event, $speaker)->token;
    }

    /**
     * A file with this content.
     */
    public function file(string $content = "%PDF-1.7\n"): string
    {
        new Filesystem()->mkdir($this->directory);
        $path = $this->directory.'/upload-'.bin2hex(random_bytes(4));
        file_put_contents($path, $content);

        return $path;
    }

    /**
     * What the events heard say, in order: the short name of the class.
     *
     * @return list<string>
     */
    public function heard(): array
    {
        return array_map(static fn (object $event): string => substr((string) strrchr($event::class, '\\'), 1), $this->listeners->heard());
    }
}
