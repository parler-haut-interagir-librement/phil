<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Unit\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Phil\ContentBundle\Domain\Dimension\DimensionKey;
use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingClaim;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;
use Phil\DirectoryBundle\Domain\ValueObject\Words;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineUserErasure;
use Phil\DirectoryBundle\Tests\Fixture\FlushCounter;
use Phil\DirectoryBundle\Tests\Fixture\ListingSchema;
use Phil\LocaleDimensions\Version;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The erasure flushes once every `BATCH` entities walked — the versions, then the listings, counted as one run —,
 * once at the end, then the transaction does, and leaves managed what the caller held and nothing else.
 */
#[CoversClass(DoctrineUserErasure::class)]
final class DoctrineUserErasureTest extends TestCase
{
    public function testAFlushEndsTheWalkAndNoneComesBeforeTheBatchIsFull(): void
    {
        $manager = $this->manager();
        $listing = $this->listing($manager, 'ada');
        $this->version($manager, $listing, 1, 'ada');
        $manager->flush();
        $manager->clear();

        $flushes = new FlushCounter($manager);

        self::assertSame(2, new DoctrineUserErasure($manager)->erase('ada'), 'The version and the listing.');
        self::assertSame(2, $flushes->count, "Two entities walked: the final flush, and the transaction's own.");
    }

    public function testTheBatchIsFlushedWhenItIsFullWhateverTheOrderOfTheWalk(): void
    {
        $manager = $this->manager();
        $listing = $this->listing($manager, 'ada');

        for ($number = 1; $number <= DoctrineUserErasure::BATCH; ++$number) {
            $this->version($manager, $listing, $number, 'ada');
        }

        $manager->flush();
        $manager->clear();

        $flushes = new FlushCounter($manager);

        self::assertSame(DoctrineUserErasure::BATCH + 1, new DoctrineUserErasure($manager)->erase('ada'));
        self::assertSame(3, $flushes->count, 'The versions fill a batch, then the end of the walk, then the transaction.');
    }

    public function testTheListingsFillTheBatchToo(): void
    {
        $manager = $this->manager();

        for ($i = 0; $i < DoctrineUserErasure::BATCH; ++$i) {
            $this->listing($manager, 'ada');
        }

        $manager->flush();
        $manager->clear();

        $flushes = new FlushCounter($manager);

        self::assertSame(DoctrineUserErasure::BATCH, new DoctrineUserErasure($manager)->erase('ada'));
        self::assertSame(3, $flushes->count);
    }

    public function testOnlyWhatTheCallerHeldStaysManaged(): void
    {
        $manager = $this->manager();
        $held = $this->listing($manager, 'ada');
        $heldVersion = $this->version($manager, $held, 1, 'ada');
        $other = $this->listing($manager, 'grace');
        $otherVersion = $this->version($manager, $other, 1, 'ada');
        $manager->flush();
        $manager->clear();

        $held = $manager->find(Listing::class, $held->id());
        $heldVersion = $manager->find(ListingDimension::class, $heldVersion->id());
        self::assertInstanceOf(Listing::class, $held);
        self::assertInstanceOf(ListingDimension::class, $heldVersion);

        self::assertSame(3, new DoctrineUserErasure($manager)->erase('ada'), 'Two versions, and the listing it wrote.');
        self::assertTrue($manager->contains($held));
        self::assertTrue($manager->contains($heldVersion));
        self::assertNull($held->author());
        self::assertNull($heldVersion->getEditedBy());
        self::assertSame(2, $manager->getUnitOfWork()->size(), 'The listing and the version the caller held.');
        self::assertFalse($manager->contains($other));
        self::assertFalse($manager->contains($otherVersion));
        self::assertSame([], $manager->getConnection()->fetchFirstColumn("SELECT id FROM phil_directory_listing_dimension WHERE edited_by = 'ada'"));
    }

    public function testOnlyTheClaimsOfTheUserAreDeleted(): void
    {
        $manager = $this->manager();
        $listing = $this->listing($manager, 'grace')->id();

        foreach (['ada', 'alan'] as $claimant) {
            $manager->persist(new ListingClaim($listing, $claimant, Words::of('Notre site.'), new DateTimeImmutable('2027-01-01')));
        }

        $manager->flush();
        $manager->clear();

        self::assertSame(1, new DoctrineUserErasure($manager)->erase('ada'));
        self::assertSame(['alan'], $manager->getConnection()->fetchFirstColumn('SELECT claimant FROM phil_directory_claim'));
    }

    private function manager(): EntityManager
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $manager = ListingSchema::manager($connection, false);

        foreach (ListingSchema::of($connection, false)->getTables() as $table) {
            $connection->createSchemaManager()->createTable($table);
        }

        return $manager;
    }

    private function listing(EntityManager $manager, string $author): Listing
    {
        $listing = new Listing();
        $listing->assign('podcast', $author);

        $manager->persist($listing);

        return $listing;
    }

    private function version(EntityManager $manager, Listing $listing, int $number, string $editedBy): ListingDimension
    {
        $version = new ListingDimension($listing, DimensionKey::unlocalized(Stage::Draft, Version::of($number)));
        $version->setEditedBy($editedBy);

        $manager->persist($version);

        return $version;
    }
}
