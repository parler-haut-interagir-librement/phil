<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Unit\Infrastructure\Privacy;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Phil\ContentBundle\Application\Pipeline\ContentNormalizer;
use Phil\ContentBundle\Domain\Dimension\DimensionKey;
use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\DirectoryBundle\Application\Capability\EditedByPipeline;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;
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

    private function listing(EntityManager $manager, string $genre, string $author): Listing
    {
        $listing = new Listing();
        $listing->assign($genre, $author);

        $manager->persist($listing);

        return $listing;
    }

    private function version(EntityManager $manager, Listing $listing, DimensionKey $key, string $editedBy): void
    {
        $version = new ListingDimension($listing, $key);
        $version->setEditedBy($editedBy);

        $manager->persist($version);
    }
}
