<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\ClassifiedsBundle\Application\AdBoard;
use Phil\ClassifiedsBundle\Application\AdChanges;
use Phil\ClassifiedsBundle\Application\AdContent;
use Phil\ClassifiedsBundle\Application\AdPhotos;
use Phil\ClassifiedsBundle\Application\AdResponses;
use Phil\ClassifiedsBundle\Application\AdRules;
use Phil\ClassifiedsBundle\Application\Ads;
use Phil\ClassifiedsBundle\Application\AdUpkeep;
use Phil\ClassifiedsBundle\Domain\Category\Categories;
use Phil\ClassifiedsBundle\Domain\Category\Category;
use Phil\ClassifiedsBundle\Domain\Category\Field;
use Phil\ClassifiedsBundle\Domain\Category\RiskNotice;
use Phil\ClassifiedsBundle\Domain\Description;
use Phil\ClassifiedsBundle\Domain\HandoverEvent;
use Phil\ClassifiedsBundle\Domain\Hours;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Model\AdResponse;
use Phil\ClassifiedsBundle\Domain\Place\MeetingPlaces;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\ClassifiedsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ClassifiedsBundle\Infrastructure\Doctrine\DoctrineAdRepository;
use Phil\ClassifiedsBundle\Infrastructure\Doctrine\DoctrineAdResponseRepository;
use Phil\Listings\KindPolicies;
use Phil\Listings\KindPolicy;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Moderation;
use Phil\Listings\Responder;
use Phil\Listings\ResponseId;
use Phil\Listings\Title;
use Phil\Money\Currency;
use Phil\Money\Money;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

/**
 * The services of the bundle on SQLite in memory, or on the connection given, on 20 March 2027 at noon. Three
 * categories: `games` with a field of each type, `toys` with a risk notice, `knives` for adults; two meeting places; an
 * event, `spring`, on 10 April from 9:00 to 17:00 in Toronto.
 */
final readonly class World
{
    public const string NOW = '2027-03-20 12:00:00 UTC';

    public MockClock $clock;

    public EntityManager $entityManager;

    public DoctrineAdRepository $repository;

    public DoctrineAdResponseRepository $answers;

    public RecordingDispatcher $dispatcher;

    public Community $community;

    public PhotosInMemory $store;

    public Fairs $fairs;

    public KindPolicy $policy;

    public Categories $categories;

    public MeetingPlaces $places;

    public AdRules $rules;

    public AdChanges $changes;

    public Ads $ads;

    public AdBoard $board;

    public AdPhotos $photos;

    public AdResponses $responses;

    public AdUpkeep $upkeep;

    public function __construct(
        ?Connection $connection = null,
        bool $create = true,
        Moderation $moderation = Moderation::AfterPublication,
        int $reportsToHide = 3,
        int $maxOpenResponses = 50,
        ?int $editHours = 24,
        int $closedDays = 7,
        string $kind = 'classifieds',
        bool $told = true,
    ) {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager($connection ?? DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        $this->entityManager->getEventManager()->addEventListener([Events::loadClassMetadata], new BinaryKeysListener());

        if ($create) {
            $tool = new SchemaTool($this->entityManager);
            $tables = $this->entityManager->getMetadataFactory()->getAllMetadata();
            $tool->dropSchema($tables);
            $tool->createSchema($tables);
        }

        $this->clock = new MockClock(self::NOW);
        $this->repository = new DoctrineAdRepository($this->entityManager);
        $this->answers = new DoctrineAdResponseRepository($this->entityManager);
        $this->dispatcher = new RecordingDispatcher();
        $this->community = new Community();
        $this->store = new PhotosInMemory();
        $this->fairs = new Fairs();
        $this->fairs->events['spring'] = self::spring();
        $this->policy = KindPolicy::of(ListingKind::of($kind), 30, 3, 30, 3, $moderation, $reportsToHide, null, true, $maxOpenResponses, $editHours);
        $this->categories = new Categories([
            Category::of('games', 'Board games', [
                Field::choice('condition', 'Condition', ['new' => 'New', 'used' => 'Used'], required: true),
                Field::choice('languages', 'Languages', ['en' => 'English', 'fr' => 'French', '38' => 'Size 38'], multiple: true),
                Field::number('players', 'Players', 1, 100),
                Field::flag('complete', 'Complete'),
            ]),
            Category::of('toys', 'Toys', [], RiskNotice::of(['en' => 'https://recalls.example/en', 'fr' => 'https://recalls.example/fr'])),
            Category::of('knives', 'Knives', minimumAge: 18),
        ]);
        $this->places = MeetingPlaces::create([
            'station' => ['label' => 'Police station', 'address' => '1 Main Street', 'neutral_zone' => true, 'note' => 'Open day and night', 'link' => 'https://city.example/zone'],
            'library' => ['label' => null, 'address' => '2 Main Street', 'neutral_zone' => false, 'note' => null, 'link' => null],
        ]);
        $this->rules = new AdRules($this->categories, ['CAD', 'USD'], $this->places, $this->fairs);
        $this->changes = new AdChanges($this->repository, $this->policy, $this->clock, $told ? $this->dispatcher : null);
        $this->ads = new Ads($this->repository, $this->answers, $this->changes, $this->rules, $this->policy, $this->clock, $closedDays);
        $this->board = new AdBoard($this->repository, $this->answers, $this->categories, $this->policy->kind, $this->community, $this->clock, ['CAD', 'USD'], $this->community);
        $this->photos = new AdPhotos($this->store, $this->board, $this->changes, $this->policy, 3, 100_000);
        $this->responses = new AdResponses($this->answers, $this->board, $this->changes, new Responder(new KindPolicies([$this->policy]), $this->community, $this->community, $this->answers, $this->clock), $this->community);
        $this->upkeep = new AdUpkeep($this->repository, $this->changes, $this->store, $this->policy, $this->clock, 365);
    }

    public static function spring(): HandoverEvent
    {
        return HandoverEvent::of('spring', 'Spring Fair', self::at('2027-04-10 09:00'), self::at('2027-04-10 17:00'), new DateTimeZone('America/Toronto'));
    }

    /**
     * An instant on the clock of Toronto.
     */
    public static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('America/Toronto'));
    }

    public static function hours(string $from, string $to): Hours
    {
        return new Hours(self::at($from), self::at($to));
    }

    public static function dollars(string $amount, string $currency = 'CAD'): Money
    {
        return Money::ofDecimal($amount, Currency::of($currency));
    }

    public static function id(string $id): ListingId
    {
        return ListingId::of($id);
    }

    public static function member(string $id): MemberId
    {
        return MemberId::of($id);
    }

    /**
     * @param array<string, list<string>|int|bool> $fields
     * @param list<Hours>                          $hours
     * @param list<string>                         $places
     */
    public static function content(
        string $title = 'Cooperative board game',
        string $category = 'games',
        string $description = 'Complete, played twice.',
        ?Price $price = null,
        ?Location $location = null,
        array $fields = ['condition' => ['used']],
        ?string $event = null,
        array $hours = [],
        ?int $minimumAge = null,
        array $places = [],
    ): AdContent {
        return new AdContent(Title::of($title), $category, Description::of($description), $price ?? Price::amount(self::dollars('25.00')), $location ?? Location::area('Rosemont', '12 Example Street'), 'games' === $category ? $fields : [], $event, $hours, $minimumAge, $places);
    }

    /**
     * Moves the clock: `+1 day`, or an instant.
     */
    public function travel(string $to): void
    {
        $this->clock->modify($to);
    }

    public function draft(string $id = 'ad-1', string $author = 'ada', ?AdContent $content = null): Ad
    {
        return $this->ads->draft(self::id($id), self::member($author), $content ?? self::content());
    }

    /**
     * An ad its author submitted: published, but where a moderator reads first.
     */
    public function ad(string $id = 'ad-1', string $author = 'ada', ?AdContent $content = null): Ad
    {
        $this->draft($id, $author, $content);

        return $this->ads->submit(self::id($id), self::member($author));
    }

    public function respond(string $respondent = 'bob', string $ad = 'ad-1', ?string $id = null): AdResponse
    {
        return $this->responses->respond(self::id($ad), ResponseId::of($id ?? $respondent.'-'.$ad), self::member($respondent));
    }

    public function accepted(string $respondent = 'bob', string $ad = 'ad-1', string $author = 'ada'): AdResponse
    {
        return $this->responses->accept(ResponseId::of($this->respond($respondent, $ad)->id), self::member($author));
    }

    /**
     * The ad as the database holds it, read again.
     */
    public function stored(string $id = 'ad-1'): Ad
    {
        $this->entityManager->clear();

        return $this->repository->get(self::id($id)) ?? throw new RuntimeException('The ad is gone.');
    }

    /**
     * How many rows each table holds: ads, responses.
     *
     * @phpstan-impure
     *
     * @return list<int>
     */
    public function rows(): array
    {
        return array_map(function (string $table): int {
            $count = $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table);

            return is_numeric($count) ? (int) $count : throw new RuntimeException('A count is a number.');
        }, [Ad::TABLE, AdResponse::TABLE]);
    }

    /**
     * @param list<Ad> $ads
     *
     * @return list<string>
     */
    public static function ids(array $ads): array
    {
        return array_map(static fn (Ad $ad): string => $ad->id, $ads);
    }
}
