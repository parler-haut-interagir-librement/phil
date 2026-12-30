<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Tests\Integration;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\DoctrineBehaviours\AllowVersionRestore;
use Phil\DoctrineBehaviours\DeactivatedFilter;
use Phil\DoctrineBehaviours\FixedOwner;
use Phil\DoctrineBehaviours\ListedPersonalFields;
use Phil\DoctrineBehaviours\OwnerEraser;
use Phil\DoctrineBehaviours\OwnerId;
use Phil\DoctrineBehaviours\PersonalFieldPolicy;
use Phil\DoctrineBehaviours\Positions;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Database;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Article;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Bike;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Course;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Lamp;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Lesson;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Manual;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Message;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Profile;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Recipe;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\RecipeTranslation;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Tag;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Ticket;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\MutableBlame;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\TicketPeriod;
use Phil\DoctrineBehaviours\Translations;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Phil\DoctrineBehaviours\VersionEraser;
use Phil\DoctrineBehaviours\Versions;
use Phil\DoctrineBehaviours\VersionStore;
use Phil\LocaleDimensions\FallbackChain;
use Phil\LocaleDimensions\Locale;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The SQL that depends on a database, on a real server: the spelling of true in the filter and in the columns, the
 * moments written and read in UTC, the slugs found by `IN` within a scope, the positions moved in a transaction, the
 * state of a version in a JSON column, a UUID in a `guid` column. Each subclass names the environment variable that
 * holds the URL of its server; without it, the test is skipped.
 */
abstract class RealDatabaseTestCase extends TestCase
{
    private ?EntityManager $database = null;

    private MockClock $clock;

    /**
     * @var array<string, mixed>
     */
    private array $parameters = [];

    /**
     * @return non-empty-string
     */
    abstract protected static function urlVariable(): string;

    /**
     * The statement that makes the session give up waiting for a lock after a second.
     *
     * @return non-empty-string
     */
    abstract protected static function lockTimeout(): string;

    #[Override]
    protected function setUp(): void
    {
        $url = getenv(static::urlVariable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', static::urlVariable()));
        }

        $this->clock = new MockClock(new DateTimeImmutable('2026-11-04 13:00 UTC'));
        $this->parameters = new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url);
        $this->database = Database::onConnection($this->clock, new MutableBlame('ada'), new FixedOwner(new OwnerId('owner-1')), $this->parameters);
    }

    public function testOfTwoRevisionsThatMeetTheSecondWaitsAndKeepsTheTextOfTheFirst(): void
    {
        $manager = $this->database ?? self::fail('setUp() connects.');
        $manager->persist(new Message('m1', 'One', 'ada'));
        $manager->flush();
        /** @phpstan-ignore argument.type (the parameters of a test, as DriverManager documents them) */
        $other = new EntityManager(DriverManager::getConnection($this->parameters), $manager->getConfiguration());
        $other->getConnection()->executeStatement(static::lockTimeout());
        $first = $manager->find(Message::class, 'm1');
        $second = $other->find(Message::class, 'm1');
        self::assertInstanceOf(Message::class, $first);
        self::assertInstanceOf(Message::class, $second);
        $versions = new Versions($manager, $this->clock, new AllowVersionRestore());
        $late = new Versions($other, $this->clock, new AllowVersionRestore());
        $revise = static fn (Message $message, string $text, string $author): Closure => static function () use ($message, $text, $author): bool {
            $message->text = $text;
            $message->author = $author;

            return true;
        };

        $versions->revise($first, static function () use ($late, $second, $revise, $first): bool {
            try {
                $late->revise($second, $revise($second, 'Never written', 'mod'));
                self::fail('A revision waits for the one that holds the row.');
            } catch (DriverException $driverException) {
                self::assertStringContainsStringIgnoringCase('lock', $driverException->getMessage());
            }

            return $revise($first, 'Two', 'ada')();
        });

        self::assertSame('One', $second->text, 'the second read the record before the first was saved');
        $late->revise($second, $revise($second, 'Three', 'mod'));

        self::assertSame(
            [[2, 'ada', 'Two'], [1, 'ada', 'One']],
            array_map(static fn (RecordVersion $version): array => [$version->number(), $version->createdBy(), $version->state()['text']], $late->list($second)),
        );
        self::assertSame([['text' => 'Three'], 3], [$second->versionedState(), $second->versionNumber()]);
        self::assertSame(2, new VersionStore($other)->reattribute(Message::class, 'ada', 'ghost'));
        self::assertSame(2, new VersionStore($other)->delete(Message::class, ['m1']));
        $other->close();
        $other->getConnection()->close();
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->database instanceof EntityManager) {
            new SchemaTool($this->database)->dropSchema($this->database->getMetadataFactory()->getAllMetadata());
            $this->database->getConnection()->close();
        }
    }

    public function testAMomentIsWrittenAndReadBackInUtc(): void
    {
        $manager = $this->manager();
        $article = new Article('a', 'Bonjour');
        $article->stampCreated(new DateTimeImmutable('2026-11-04 08:00', new DateTimeZone('America/Toronto')));

        $manager->persist($article);
        $manager->flush();
        $manager->clear();

        self::assertSame('2026-11-04 13:00:00', $manager->getConnection()->fetchOne("SELECT created_at FROM article WHERE id = 'a'"));
        self::assertSame('2026-11-04T13:00:00+00:00', $manager->find(Article::class, 'a')?->createdAt()?->format('c'));
    }

    public function testTheFilterHidesWhatIsDeactivated(): void
    {
        $manager = $this->manager();
        $lamp = new Lamp('l');
        $manager->persist($lamp);
        $manager->persist(new Lamp('k'));
        $manager->flush();

        $lamp->deactivate();
        $manager->flush();
        $manager->clear();

        self::assertNull($manager->find(Lamp::class, 'l'));
        self::assertCount(1, $manager->getRepository(Lamp::class)->findAll());
        $manager->getFilters()->disable(DeactivatedFilter::NAME);
        self::assertFalse($manager->find(Lamp::class, 'l')?->isActive());
        $manager->getFilters()->enable(DeactivatedFilter::NAME);
    }

    public function testASlugIsNumberedByWhatTheTableHolds(): void
    {
        $manager = $this->manager();
        $first = new Tag('a', 'Bonjour');
        $manager->persist($first);
        $manager->flush();

        $second = new Tag('b', 'Bonjour');
        $third = new Tag('c', 'Bonjour');
        $manager->persist($second);
        $manager->persist($third);
        $manager->flush();

        self::assertSame(['bonjour', 'bonjour-2', 'bonjour-3'], [$first->slug(), $second->slug(), $third->slug()]);
    }

    public function testAVersionComesBackFromItsColumn(): void
    {
        $manager = $this->manager();
        $versions = new Versions($manager, $this->clock, new AllowVersionRestore());
        $manual = new Manual('m', 'Été', 'Corps « accentué »');
        $versions->freeze($manual);
        $manual->title = 'Deux';
        $manager->flush();
        $versions->restore($manual, 1);
        $manager->clear();

        $reread = $manager->find(Manual::class, 'm');
        self::assertInstanceOf(Manual::class, $reread);
        self::assertSame(['Été', 3, false], [$reread->title, $reread->versionNumber(), $reread->isVersionFrozen()]);
        self::assertEquals(['title' => 'Été', 'body' => 'Corps « accentué »'], $versions->get($reread, 1)?->state());
    }

    public function testADatedIdentifierKeepsItsTime(): void
    {
        $manager = $this->manager();
        $ticket = new Ticket('sujet');
        $manager->persist($ticket);
        $manager->flush();
        $manager->clear();

        $reread = $manager->find(Ticket::class, $ticket->datedId());
        self::assertSame('2026-11-04T13:00:00+00:00', $reread?->datedIdTime()?->format('c'));
    }

    public function testAPeriodIsFoundByItsDatedIdentifiers(): void
    {
        TicketPeriod::persist($this->manager());

        self::assertSame(TicketPeriod::ALL, TicketPeriod::inKeyOrder($this->manager()));
        self::assertSame(TicketPeriod::NOVEMBER, TicketPeriod::between($this->manager(), new DateTimeImmutable('2026-11-01 00:00 UTC'), new DateTimeImmutable('2026-12-01 00:00 UTC')));
        self::assertSame(['first'], TicketPeriod::between($this->manager(), new DateTimeImmutable('2026-11-01 00:00:00.000 UTC'), new DateTimeImmutable('2026-11-01 00:00:00.001 UTC')));
        self::assertSame([], TicketPeriod::between($this->manager(), new DateTimeImmutable('2026-11-01 00:00:00.001 UTC'), new DateTimeImmutable('2026-11-15 12:34:56.789 UTC')));
    }

    public function testAnOwnerIsErased(): void
    {
        $manager = $this->manager();
        $manager->persist(new Bike('b'));
        $manager->flush();

        $eraser = new OwnerEraser($manager);

        self::assertSame(['bike' => 1], $eraser->find(new OwnerId('owner-1')));
        self::assertSame(1, $eraser->replace(new OwnerId('owner-1'), new OwnerId('former')));
    }

    public function testTheVersionsOfAnOwnerAreRedactedInTheirColumn(): void
    {
        $manager = $this->manager();
        $personal = new ListedPersonalFields([Profile::class => ['name', 'email']]);
        $versions = new Versions($manager, $this->clock, new AllowVersionRestore(), $personal, PersonalFieldPolicy::Keep);
        $versions->freeze(new Profile('p', 'Ada', 'ada@example.org', 'Bio « accentuée »'));

        $eraser = new VersionEraser($manager, $personal, $this->clock);

        self::assertSame(1, $eraser->find('owner-1'));
        self::assertSame(1, $eraser->redact('owner-1'));

        $state = $manager->getConnection()->fetchOne("SELECT state FROM phil_record_version WHERE subject_id = 'p'");
        self::assertIsString($state);
        self::assertEquals(['bio' => 'Bio « accentuée »'], json_decode($state, true, 512, \JSON_THROW_ON_ERROR));
        self::assertNotNull($manager->getConnection()->fetchOne("SELECT redacted_at FROM phil_record_version WHERE subject_id = 'p'"));
        self::assertSame(0, $eraser->find('owner-1'));
        self::assertSame(0, $eraser->stripPersonalFields());
    }

    public function testTwoErasuresOfOneVersionThatMeetBringNothingBack(): void
    {
        $manager = $this->manager();
        $versions = new Versions($manager, $this->clock, new AllowVersionRestore());
        $manual = new Manual('m', 'Titre', 'Texte');
        $versions->freeze($manual);
        /** @phpstan-ignore argument.type (the parameters of a test, as DriverManager documents them) */
        $other = new EntityManager(DriverManager::getConnection($this->parameters), $manager->getConfiguration());
        $eraser = static fn (EntityManager $on, MockClock $clock): VersionEraser => new VersionEraser($on, new ListedPersonalFields([]), $clock);

        $manager->getConnection()->beginTransaction();
        self::assertCount(1, $versions->list($manual), 'the snapshot of the transaction, on MySQL');
        $eraser($other, $this->clock)->redactVersion($manual, 1, ['title']);
        $eraser($manager, $this->clock)->redactVersion($manual, 1, ['body']);
        $manager->getConnection()->commit();

        $versions = new Versions($other, $this->clock, new AllowVersionRestore());
        self::assertSame([], $versions->get($manual, 1)?->state());
        self::assertSame([], $versions->list($manual, 10, 1));
        $other->getConnection()->close();
    }

    public function testRecordsAreOrderedAndMovedWithinTheirGroup(): void
    {
        $manager = $this->manager();
        $music = new Course('music');
        $lessons = [new Lesson('a', 'Intro', $music), new Lesson('b', 'Intro', $music), new Lesson('c', 'Intro', $music)];
        $manager->persist($music);

        foreach ($lessons as $lesson) {
            $manager->persist($lesson);
        }

        $manager->flush();

        self::assertSame(['intro', 'intro-2', 'intro-3'], array_map(static fn (Lesson $lesson): ?string => $lesson->slug(), $lessons));
        self::assertSame([1, 2, 3], array_map(static fn (Lesson $lesson): ?int => $lesson->position(), $lessons));

        $positions = new Positions($manager);
        $positions->moveBefore($lessons[2], $lessons[0]);
        $positions->moveLast($lessons[1]);

        $manager->clear();

        /** @var list<Lesson> $ordered */
        $ordered = $manager->getRepository(Lesson::class)->findBy([], ['position' => 'ASC']);
        self::assertSame(['c', 'a', 'b'], array_map(static fn (Lesson $lesson): string => $lesson->id, $ordered));
    }

    public function testAMoveToAnEndWaitsForAnotherMoveInItsGroup(): void
    {
        $manager = $this->manager();
        $music = new Course('music');
        $chess = new Course('chess');
        $lessons = [new Lesson('a', 'Intro', $music), new Lesson('b', 'Scales', $music), new Lesson('c', 'Chords', $music), new Lesson('d', 'Openings', $chess)];
        $manager->persist($music);
        $manager->persist($chess);

        foreach ($lessons as $lesson) {
            $manager->persist($lesson);
        }

        $manager->flush();
        $positions = new Positions($manager);
        $manager->getConnection()->executeStatement(static::lockTimeout());

        /** @phpstan-ignore argument.type (the parameters of a test, as DriverManager documents them) */
        $other = DriverManager::getConnection($this->parameters);
        $other->beginTransaction();

        try {
            // Another move in the same group holds the row of its first lesson.
            $other->executeStatement("UPDATE lesson SET position = position WHERE id = 'a'");

            foreach ([$positions->moveFirst(...), $positions->moveLast(...)] as $move) {
                try {
                    $move($lessons[2]);
                    self::fail('A move to an end waits for the other move in its group.');
                } catch (DriverException $timeout) {
                    // MySQL reports a lock wait timeout, PostgreSQL a lock it could not get in time.
                    self::assertStringContainsStringIgnoringCase('lock', $timeout->getMessage());
                }
            }

            $positions->moveLast($lessons[3]);
            self::assertSame(1, $lessons[3]->position(), 'a move in another group does not wait');
        } finally {
            $other->rollBack();
            $other->close();
        }

        $positions->moveFirst($lessons[2]);
        $positions->moveLast($lessons[0]);

        $manager->clear();

        /** @var list<Lesson> $ordered */
        $ordered = $manager->getRepository(Lesson::class)->findBy(['course' => 'music'], ['position' => 'ASC']);
        self::assertSame(['c', 'b', 'a'], array_map(static fn (Lesson $lesson): string => $lesson->id, $ordered), 'once released, the moves go through');
    }

    public function testTranslationsAreReadAlongTheChainAndOnePerLocale(): void
    {
        $manager = $this->manager();
        $recipes = [new Recipe('crepes'), new Recipe('waffles')];
        $translations = new Translations($manager);

        foreach ($recipes as $recipe) {
            $manager->persist($recipe);
        }

        $manager->flush();
        $french = $translations->translate($recipes[0], Locale::fromString('fr'));
        self::assertInstanceOf(RecipeTranslation::class, $french);
        $french->title = 'Crêpes';
        $english = $translations->translate($recipes[1], Locale::fromString('en'));
        self::assertInstanceOf(RecipeTranslation::class, $english);
        $english->title = 'Waffles';
        $manager->flush();
        $manager->clear();

        $loaded = $manager->getRepository(Recipe::class)->findBy([], ['id' => 'ASC']);
        $set = $translations->preload($loaded, FallbackChain::of([Locale::fromString('fr_CA'), Locale::fromString('fr'), Locale::fromString('en')]));

        self::assertSame(['fr', 'en'], array_map(static fn (Recipe $recipe): ?string => $set->of($recipe)?->locale()->value, $loaded));
        self::assertSame('crepes', $set->of($loaded[0]) instanceof RecipeTranslation ? $set->of($loaded[0])->slug() : null);

        $this->expectException(UniqueConstraintViolationException::class);
        $manager->getConnection()->insert('recipe_translation', ['id' => 'other', 'recipe_id' => 'crepes', 'locale' => 'fr', 'title' => 'Crêpes', 'version_number' => 1, 'version_frozen' => false], ['version_frozen' => 'boolean']);
    }

    private function manager(): EntityManager
    {
        self::assertInstanceOf(EntityManager::class, $this->database);

        return $this->database;
    }
}
