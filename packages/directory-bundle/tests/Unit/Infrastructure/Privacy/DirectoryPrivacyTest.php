<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Phil\ContentBundle\Application\Pipeline\ContentNormalizer;
use Phil\ContentBundle\Domain\Dimension\DimensionKey;
use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\DirectoryBundle\Application\Capability\EditedByPipeline;
use Phil\DirectoryBundle\Application\Capability\GenreDataPipeline;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingClaim;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;
use Phil\DirectoryBundle\Domain\ValueObject\Words;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineUserErasure;
use Phil\DirectoryBundle\Infrastructure\Privacy\DirectoryPrivacy;
use Phil\DirectoryBundle\Tests\Fixture\ListingSchema;
use Phil\IndexingConsent\Indexing;
use Phil\LocaleDimensions\Locale;
use Phil\LocaleDimensions\Version;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DirectoryPrivacy::class)]
final class DirectoryPrivacyTest extends TestCase
{
    public function testTheExportGivesWhatThePersonWroteAndTheErasureTakesTheirIdentifierOff(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $manager = ListingSchema::manager($connection, false);

        foreach (ListingSchema::of($connection, false)->getTables() as $table) {
            $connection->createSchemaManager()->createTable($table);
        }

        $written = $this->listing($manager, 'podcast', 'ada');
        $written->changeIndexing(Indexing::NotIndexed);

        $edited = $this->listing($manager, 'shop', 'grace');
        $edited->addEditor('ada');

        $other = $this->listing($manager, 'shop', 'grace');
        $this->version($manager, $written, DimensionKey::unlocalized(Stage::Draft, Version::of(1)), 'ada');
        $this->version($manager, $edited, DimensionKey::localized(Locale::fromString('fr'), Stage::Live, Version::of(2)), 'ada');
        $this->version($manager, $other, DimensionKey::unlocalized(Stage::Draft, Version::of(1)), 'grace');
        $manager->flush();
        $manager->clear();

        $privacy = new DirectoryPrivacy($manager, new DoctrineUserErasure($manager), new ContentNormalizer([new EditedByPipeline()]));
        $ada = DataSubject::fromString('ada');
        $export = $privacy->export($ada);

        self::assertSame(DirectoryPrivacy::MODULE, $privacy->module()->value);
        self::assertSame(['listings', 'versions'], array_keys($export));
        self::assertEqualsCanonicalizing([
            ['id' => $written->id()->toString(), 'genre' => 'podcast', 'role' => 'author', 'indexing' => 'not_indexed', 'closed' => false, 'closedOn' => null, 'hidden' => false, 'confirmedAt' => null],
            ['id' => $edited->id()->toString(), 'genre' => 'shop', 'role' => 'editor', 'indexing' => 'listed', 'closed' => false, 'closedOn' => null, 'hidden' => false, 'confirmedAt' => null],
        ], $export['listings']);
        self::assertEqualsCanonicalizing([
            ['listing' => $written->id()->toString(), 'locale' => null, 'stage' => 'draft', 'version' => 1, 'content' => ['editedBy' => 'ada'], 'refusal' => null],
            ['listing' => $edited->id()->toString(), 'locale' => 'fr', 'stage' => 'live', 'version' => 2, 'content' => ['editedBy' => 'ada'], 'refusal' => null],
        ], $export['versions']);
        self::assertSame([], $privacy->export(DataSubject::fromString('nobody')));

        $report = $privacy->erase($ada);

        self::assertSame(DirectoryPrivacy::MODULE, $report->module->value);
        self::assertSame(['phil_directory_listing' => ErasureEffect::Redacted, 'phil_directory_listing_dimension' => ErasureEffect::Redacted, 'phil_directory_claim' => ErasureEffect::Deleted], $report->effects);
        self::assertSame([], $privacy->export($ada));
        self::assertCount(2, (array) $privacy->export(DataSubject::fromString('grace'))['listings']);
    }

    public function testTheContactCardsOfThePersonAreExportedAndErasedWhoeverWroteThem(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $manager = ListingSchema::manager($connection, false);

        foreach (ListingSchema::of($connection, false)->getTables() as $table) {
            $connection->createSchemaManager()->createTable($table);
        }

        $listing = $this->listing($manager, 'club', 'grace');
        $ada = ['card' => ['name' => 'Ada'], 'public' => true, 'account' => 'ada'];
        $reserved = ['card' => ['name' => 'Ada L.'], 'account' => 'ada'];
        $grace = ['card' => ['name' => 'Grace'], 'public' => false, 'account' => 'grace'];
        $rows = [
            $this->version($manager, $listing, DimensionKey::unlocalized(Stage::Draft, Version::of(1)), 'grace'),
            $this->version($manager, $listing, DimensionKey::unlocalized(Stage::Live, Version::of(1)), 'grace'),
            $this->version($manager, $listing, DimensionKey::unlocalized(Stage::Draft, Version::of(2)), 'alan'),
        ];
        $rows[0]->setContacts([$ada, $grace]);
        $rows[1]->setContacts([$ada, $grace]);
        $rows[2]->setContacts([$reserved]);
        $manager->flush();
        $manager->clear();

        $privacy = new DirectoryPrivacy($manager, new DoctrineUserErasure($manager), new ContentNormalizer([new GenreDataPipeline()]));
        $id = $listing->id()->toString();

        // The same card in two versions is given once.
        self::assertEqualsCanonicalizing([
            ['listing' => $id, 'public' => true, 'card' => ['name' => 'Ada']],
            ['listing' => $id, 'public' => false, 'card' => ['name' => 'Ada L.']],
        ], $privacy->export(DataSubject::fromString('ada'))['contacts'] ?? null);

        // Whoever wrote a version is given it without the accounts of the others.
        $versions = $privacy->export(DataSubject::fromString('grace'))['versions'] ?? [];
        self::assertIsArray($versions);
        self::assertCount(2, $versions);

        foreach ($versions as $version) {
            self::assertIsArray($version);
            self::assertIsArray($version['content']);
            self::assertIsArray($version['content']['contacts']);
            self::assertSame([null, 'grace'], array_column($version['content']['contacts'], 'account'));
            self::assertSame([['name' => 'Ada'], ['name' => 'Grace']], array_column($version['content']['contacts'], 'card'));
        }

        $privacy->erase(DataSubject::fromString('ada'));
        $manager->clear();

        self::assertSame([], $privacy->export(DataSubject::fromString('ada')));
        self::assertStringNotContainsString('Ada', json_encode($connection->fetchFirstColumn('SELECT contacts FROM phil_directory_listing_dimension WHERE contacts IS NOT NULL'), \JSON_THROW_ON_ERROR));
        self::assertCount(1, (array) $privacy->export(DataSubject::fromString('grace'))['contacts']);
    }

    public function testTheClaimsOfThePersonOnlyAreExportedAndDeleted(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $manager = ListingSchema::manager($connection, false);

        foreach (ListingSchema::of($connection, false)->getTables() as $table) {
            $connection->createSchemaManager()->createTable($table);
        }

        $asked = new DateTimeImmutable('2027-01-01 12:00 UTC');
        $listing = $this->listing($manager, 'club', 'grace')->id();
        $pending = new ListingClaim($listing, 'ada', Words::of('Notre site.'), $asked);
        $refused = new ListingClaim($this->listing($manager, 'club', 'grace')->id(), 'ada', Words::of('Le courriel du club.'), $asked);
        $refused->refuse(Words::of('Une autre personne.'), $asked->modify('+1 day'));

        // Written out of order: the export follows the one they were made in.
        foreach ([$refused, $pending, new ListingClaim($listing, 'alan', Words::of('Moi.'), $asked)] as $claim) {
            $manager->persist($claim);
        }

        $manager->flush();
        $manager->clear();

        $privacy = new DirectoryPrivacy($manager, new DoctrineUserErasure($manager), new ContentNormalizer([]));

        self::assertSame(['claims' => [
            ['listing' => $listing->toString(), 'status' => 'pending', 'askedAt' => '2027-01-01T12:00:00+00:00', 'decidedAt' => null, 'proof' => 'Notre site.', 'reason' => null],
            ['listing' => $refused->listing()->toString(), 'status' => 'refused', 'askedAt' => '2027-01-01T12:00:00+00:00', 'decidedAt' => '2027-01-02T12:00:00+00:00', 'proof' => 'Le courriel du club.', 'reason' => 'Une autre personne.'],
        ]], $privacy->export(DataSubject::fromString('ada')));

        $privacy->erase(DataSubject::fromString('ada'));
        self::assertSame(['alan'], $connection->fetchFirstColumn('SELECT claimant FROM phil_directory_claim'));
    }

    private function listing(EntityManager $manager, string $genre, string $author): Listing
    {
        $listing = new Listing();
        $listing->assign($genre, $author);

        $manager->persist($listing);

        return $listing;
    }

    private function version(EntityManager $manager, Listing $listing, DimensionKey $key, string $editedBy): ListingDimension
    {
        $version = new ListingDimension($listing, $key);
        $version->setEditedBy($editedBy);

        $manager->persist($version);

        return $version;
    }
}
