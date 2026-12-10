<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\EasyRead\Audience;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\EasyRead;
use Phil\EasyRead\Level;
use Phil\EasyRead\Review;
use Phil\EasyRead\ReviewerRole;
use Phil\EasyRead\Status;
use Phil\EasyRead\Version;
use Phil\EasyReadBundle\Application\Exception\ValidationConflict;
use Phil\EasyReadBundle\Infrastructure\Doctrine\DbalEasyReadStore;
use Phil\EasyReadBundle\Infrastructure\Doctrine\EasyReadTables;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The Doctrine store as phil/easy-read uses it, on any platform: a version comes back whole, the workflow keeps one
 * validated version per content item, level and locale, reads page and order the versions, and a content item or a
 * member is forgotten.
 */
abstract class DbalStoreTestCase extends TestCase
{
    protected const string PREFIX = 'phil_easy_read_t_';

    protected const string PLAIN = "Vous recevez une lettre.\nLisez-la.";

    protected MockClock $clock;

    protected DbalEasyReadStore $store;

    protected EasyRead $easyRead;

    protected ContentRef $page;

    protected Audience $audience;

    /**
     * A connection whose tables of the prefix are created afresh.
     */
    abstract protected function connection(): Connection;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock(new DateTimeImmutable('2026-06-01 08:30:15.75', new DateTimeZone('America/Toronto')));
        $this->store = new DbalEasyReadStore($this->connection(), self::PREFIX);
        $this->easyRead = new EasyRead($this->store, $this->clock, panelApprovals: 2);
        $this->page = new ContentRef('page', 'Page-7');
        $this->audience = new Audience('Parents d’un nouvel élève', ['Phrases longues', 'Le français n’est pas leur première langue']);
    }

    public function testAVersionComesBackWholeInUtcToTheSecond(): void
    {
        $text = self::PLAIN."\n\nUn deuxième paragraphe, écrit avec soin. ".str_repeat('Ceci est une phrase. ', 4000);
        $version = $this->easyRead->draft('ana', $this->page, 'sha256:abc', Level::EasyRead, 'fr-CA', $this->audience, $text, 'declaration-7');

        $found = $this->store->find($version->id);

        self::assertNotNull($found);
        self::assertSame($version->id, $found->id);
        self::assertSame('page:Page-7', $found->content->key());
        self::assertSame(Level::EasyRead, $found->level);
        self::assertSame('fr-CA', $found->locale);
        self::assertSame($this->audience->toArray(), $found->audience->toArray());
        self::assertSame($version->text, $found->text);
        self::assertSame('sha256:abc', $found->sourceFingerprint);
        self::assertSame('ana', $found->author);
        self::assertSame('declaration-7', $found->disclosure);
        self::assertSame(Status::Draft, $found->status);
        self::assertSame('2026-06-01 12:30:15.000000 UTC', $found->createdAt->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-06-01 12:30:15 UTC', $found->updatedAt->format('Y-m-d H:i:s T'));
        self::assertSame([], $found->justifications);
        self::assertSame([], $found->reviews);
        self::assertNull($found->withdrawnBy);
        self::assertNull($found->withdrawalReason);
        self::assertNull($found->revisedBy);
        self::assertNull($this->store->find('01JZ0000000000000000000000'));
    }

    public function testTheWorkflowKeepsReviewsJustificationsAndOneValidatedVersion(): void
    {
        $first = $this->validated('ana', self::PLAIN);
        $this->clock->sleep(60);
        $second = $this->easyRead->draft('ana', $this->page, 'r2', Level::EasyRead, 'fr', $this->audience, 'La CNESST vous écrit.');
        $this->easyRead->revise('léa', $second->id, 'La CNESST vous écrit trois fois.');
        $this->easyRead->submit($second->id, ['capitals' => 'Le nom de l’organisme reste.', 'numbers-as-words' => 'Le nombre reste écrit.']);
        $this->easyRead->review('bob', $second->id, ReviewerRole::Editor, true, 'Clair.');
        $this->easyRead->review('zoé', $second->id, ReviewerRole::Panel, true);

        $inReview = $this->store->find($second->id);
        self::assertNotNull($inReview);
        self::assertSame(Status::InReview, $inReview->status);
        self::assertSame('léa', $inReview->revisedBy);
        self::assertSame(['capitals' => 'Le nom de l’organisme reste.', 'numbers-as-words' => 'Le nombre reste écrit.'], $inReview->justifications);
        self::assertSame([['bob', ReviewerRole::Editor, true, 'Clair.'], ['zoé', ReviewerRole::Panel, true, null]], array_map(
            static fn (Review $review): array => [$review->reviewer, $review->role, $review->approved, $review->comment],
            $inReview->reviews,
        ));
        self::assertSame('2026-06-01 12:31:15 UTC', $inReview->reviews[0]->at->format('Y-m-d H:i:s T'));

        $validated = $this->easyRead->review('yan', $second->id, ReviewerRole::Panel, true);

        self::assertSame(Status::Validated, $validated->status);
        self::assertSame(Status::Superseded, $this->store->find($first->id)?->status);
        self::assertSame($second->id, $this->easyRead->current($this->page, Level::EasyRead, 'fr')?->id);
        self::assertTrue($this->store->find($second->id)?->mayCarryEasyReadLogo());
        self::assertNull($this->easyRead->current($this->page, Level::EasyRead, 'fr', 'r1'));
        self::assertNull($this->easyRead->current($this->page, Level::EasyRead, 'en'));
        self::assertNull($this->easyRead->current($this->page, Level::PlainLanguage, 'fr'));
        self::assertNull($this->easyRead->current(new ContentRef('page', 'page-7'), Level::EasyRead, 'fr'));
    }

    public function testARejectionKeepsItsReviewsAndAWithdrawalItsReason(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);
        $this->easyRead->submit($version->id);
        $this->easyRead->review('bob', $version->id, ReviewerRole::Editor, false, 'Trop long.');

        $rejected = $this->store->find($version->id);
        self::assertSame(Status::Draft, $rejected?->status);
        self::assertSame([false], array_map(static fn (Review $review): bool => $review->approved, $rejected->reviews));

        $this->easyRead->withdraw('bob', $version->id, 'Plus utile.');
        $withdrawn = $this->store->find($version->id);

        self::assertSame(Status::Withdrawn, $withdrawn?->status);
        self::assertSame('bob', $withdrawn->withdrawnBy);
        self::assertSame('Plus utile.', $withdrawn->withdrawalReason);
    }

    public function testASecondValidatedVersionOfTheSameSlotIsRefused(): void
    {
        $this->validated('ana', self::PLAIN);
        $other = $this->easyRead->draft('ana', $this->page, 'r2', Level::EasyRead, 'fr', $this->audience, self::PLAIN);
        $validated = new Version($other->id, $other->content, $other->level, $other->locale, $other->audience, $other->text, $other->sourceFingerprint, $other->author, null, Status::Validated, $other->createdAt, $other->updatedAt);

        try {
            $this->store->save($validated);
            self::fail('The second validated version was saved.');
        } catch (ValidationConflict $validationConflict) {
            self::assertSame(\sprintf('Another version of the content item was validated at the same level and locale while version "%s" was saved.', $other->id), $validationConflict->getMessage());
        }

        self::assertSame(Status::Draft, $this->store->find($other->id)?->status);
    }

    public function testTheVersionsOfAContentItemComeInTheOrderTheyWereCreatedPageByPage(): void
    {
        $ids = [];

        foreach (['Un.', 'Deux.', 'Trois.'] as $text) {
            $ids[] = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, $text)->id;
            $this->clock->sleep(1);
        }

        $this->easyRead->draft('ana', new ContentRef('lesson', 'Page-7'), 'r1', Level::PlainLanguage, 'fr', $this->audience, 'Autre.');
        $this->easyRead->revise('léa', $ids[0], 'Un, revu.');

        self::assertSame($ids, array_map(static fn (Version $version): string => $version->id, $this->easyRead->versionsOf($this->page)));
        self::assertSame([$ids[1]], array_map(static fn (Version $version): string => $version->id, $this->easyRead->versionsOf($this->page, 1, 1)));
        self::assertSame([], $this->easyRead->versionsOf(new ContentRef('page', 'page-7')));
    }

    public function testTheVersionsInvolvingAMemberAreTheirsInEveryRole(): void
    {
        $written = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, 'Un.');
        $this->clock->sleep(1);
        $revised = $this->easyRead->draft('léa', $this->page, 'r1', Level::PlainLanguage, 'en', $this->audience, 'One.');
        $this->easyRead->revise('ana', $revised->id, 'One, revised.');
        $this->clock->sleep(1);
        $reviewed = $this->easyRead->draft('léa', $this->page, 'r1', Level::EasyRead, 'fr', $this->audience, 'Lisez la lettre.');
        $this->easyRead->submit($reviewed->id);
        $this->easyRead->review('ana', $reviewed->id, ReviewerRole::Panel, true);

        $this->clock->sleep(1);
        $withdrawn = $this->easyRead->draft('léa', $this->page, 'r1', Level::EasyRead, 'en', $this->audience, 'Two.');
        $this->easyRead->withdraw('ana', $withdrawn->id, 'Plus utile.');
        $this->easyRead->draft('Ana', $this->page, 'r1', Level::PlainLanguage, 'fr-CA', $this->audience, 'Trois.');

        self::assertSame(
            [$written->id, $revised->id, $reviewed->id, $withdrawn->id],
            array_map(static fn (Version $version): string => $version->id, $this->easyRead->exportOf('ana')),
        );
    }

    public function testForgettingAContentItemRemovesItsVersionsAndTheirReviews(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);
        $this->easyRead->submit($version->id);
        $this->easyRead->review('bob', $version->id, ReviewerRole::Editor, false, 'Non.');

        $kept = $this->easyRead->draft('ana', new ContentRef('page', 'page-7'), 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);

        $this->easyRead->forgetContent($this->page);

        self::assertNull($this->store->find($version->id));
        self::assertNotNull($this->store->find($kept->id));
        self::assertEquals(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM '.EasyReadTables::reviews(self::PREFIX)));
    }

    public function testForgettingAMemberTakesTheirNameOffAndKeepsTheVersions(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);
        $this->easyRead->revise('ana', $version->id, self::PLAIN.' Merci.');
        $this->easyRead->submit($version->id);
        $this->easyRead->review('bob', $version->id, ReviewerRole::Editor, false, 'Non.');

        $other = $this->easyRead->draft('bob', $this->page, 'r1', Level::PlainLanguage, 'en', $this->audience, 'One.');
        $this->easyRead->withdraw('ana', $other->id, 'Plus utile.');

        $untouched = $this->easyRead->draft('léa', $this->page, 'r1', Level::PlainLanguage, 'fr-CA', $this->audience, self::PLAIN);
        $this->easyRead->revise('zoé', $untouched->id, self::PLAIN.' Bonne journée.');
        $this->easyRead->submit($untouched->id);
        $this->easyRead->review('yan', $untouched->id, ReviewerRole::Editor, false, 'Pas encore.');

        $gone = $this->easyRead->draft('léa', $this->page, 'r1', Level::EasyRead, 'fr-CA', $this->audience, 'Lisez la lettre.');
        $this->easyRead->withdraw('zoé', $gone->id, 'Plus utile.');

        $this->easyRead->forgetMember('ana');
        $this->easyRead->forgetMember('bob');

        $kept = $this->store->find($untouched->id);
        self::assertNotNull($kept);
        self::assertSame(['léa', 'zoé', 'yan'], [$kept->author, $kept->revisedBy, $kept->reviews[0]->reviewer]);
        self::assertSame('zoé', $this->store->find($gone->id)?->withdrawnBy);

        $forgotten = $this->store->find($version->id);
        self::assertNotNull($forgotten);
        self::assertNull($forgotten->author);
        self::assertNull($forgotten->revisedBy);
        self::assertNull($forgotten->reviews[0]->reviewer);
        self::assertSame('Non.', $forgotten->reviews[0]->comment);
        self::assertNull($this->store->find($other->id)?->withdrawnBy);
        self::assertSame([], $this->easyRead->exportOf('ana'));
    }

    /**
     * Creates the tables of the prefix on the connection, dropping those of an earlier run.
     */
    protected static function createTables(Connection $connection): Connection
    {
        $schema = EasyReadTables::configure(Schema::editor()->create(), self::PREFIX, $connection->getDatabasePlatform());
        $manager = $connection->createSchemaManager();

        foreach (array_reverse($schema->getTables()) as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
        }

        foreach ($schema->getTables() as $table) {
            $manager->createTable($table);
        }

        return $connection;
    }

    private function validated(string $author, string $text): Version
    {
        $version = $this->easyRead->draft($author, $this->page, 'r1', Level::EasyRead, 'fr', $this->audience, $text);
        $this->easyRead->submit($version->id);
        $this->easyRead->review('bob', $version->id, ReviewerRole::Editor, true);
        $this->easyRead->review('zoé', $version->id, ReviewerRole::Panel, true);

        return $this->easyRead->review('yan', $version->id, ReviewerRole::Panel, true);
    }
}
