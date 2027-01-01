<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use ArrayObject;
use DateTimeImmutable;
use Phil\ContentBundle\Application\Exception\WriteConflict;
use Phil\ContentBundle\Application\Publication\PublishedContent;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\Import\ImportedListing;
use Phil\DirectoryBundle\Application\Import\ImportReport;
use Phil\DirectoryBundle\Application\Import\ListingImporter;
use Phil\DirectoryBundle\Application\ListingVersion;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineImportedListings;
use Phil\IndexingConsent\Indexing;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Listings created in a batch, with the addresses and the dates they had.
 */
#[CoversClass(Directory::class)]
#[CoversClass(ListingImporter::class)]
#[CoversClass(ImportReport::class)]
#[CoversClass(DoctrineImportedListings::class)]
final class ImportTest extends GenreDataTestCase
{
    public function testAListingKeepsItsAddressesItsPeopleAndItsDates(): void
    {
        $report = $this->import(new ImportedListing(
            'museum:12',
            'museum',
            [
                'fr' => ['excerptTitle' => 'Musée A', 'slug' => 'musee-a', 'bodySource' => 'Ouvert.', 'bodyFormat' => 'markdown', 'fields' => ['founded' => 1902], 'categories' => ['art']],
                'en' => ['excerptTitle' => 'Museum A', 'slug' => 'museum-a'],
            ],
            author: 'user-7',
            editors: ['user-8', 'user-9'],
            createdAt: new DateTimeImmutable('2009-03-01 08:00:00 -05:00'),
            publishedAt: new DateTimeImmutable('2011-06-02 22:30:00 -04:00'),
            indexing: Indexing::NotIndexed,
            closedOn: new DateTimeImmutable('2020-03-13'),
        ));
        self::assertSame([[], []], [$report->known, $report->refused]);
        self::assertSame(['museum:12'], array_keys($report->created));

        $listing = $this->directory->listing($report->created['museum:12']);
        self::assertSame(['museum', 'user-7', ['user-8', 'user-9'], Indexing::NotIndexed, 'museum:12'], [$listing->genre(), $listing->author(), $listing->editors(), $listing->indexing(), $listing->importKey()]);
        self::assertSame('2009-03-01T13:00:00+00:00', $listing->createdAt()?->format('c'));
        self::assertSame([true, '2020-03-13'], [$listing->isClosed(), $listing->closedOn()?->format('Y-m-d')]);

        foreach (['fr' => ['musee-a', 'Musée A'], 'en' => ['museum-a', 'Museum A']] as $locale => [$slug, $title]) {
            self::assertSame($title, $this->directory->find('museum', $slug, $locale)?->data['excerptTitle']);
            self::assertSame(['founded' => 1902], $this->directory->find('museum', $slug, $locale)->data['fields']);
            $history = $this->directory->history($report->created['museum:12'], $locale);
            self::assertCount(1, $history);
            self::assertSame(['user-7', '2011-06-03 02:30:00'], [$history[0]->editedBy, $history[0]->publishedAt?->format('Y-m-d H:i:s')]);
            self::assertSame(['2011-06-03 02:30:00'], array_map(static fn (PublishedContent $content): ?string => $content->publishedAt()?->format('Y-m-d H:i:s'), $this->directory->published('museum', $locale, category: 'art')));
        }

        // Changed here, it is a version of today.
        $this->directory->edit($report->created['museum:12'], 'fr', ['excerptTitle' => 'Musée B'], self::admin());
        self::assertSame(['2026-12-30', '2011-06-03'], array_map(static fn (ListingVersion $version): ?string => $version->publishedAt?->format('Y-m-d'), $this->directory->history($report->created['museum:12'], 'fr')));
    }

    public function testAnImportSaysWhatItRefusesAndRunsAgain(): void
    {
        $day = new DateTimeImmutable('2011-06-02');
        $club = static fn (string $key, array $data = [], ?DateTimeImmutable $publishedAt = null): ImportedListing => new ImportedListing($key, 'club', ['fr' => $data + ['excerptTitle' => $key]], publishedAt: $publishedAt);
        $first = [
            $club('1', ['slug' => 'un'], $day),
            $club('1', ['slug' => 'encore'], $day),
            $club('2', ['slug' => 'un'], $day),
            $club('3', ['slug' => 'Trois !'], $day),
            $club('4', ['slug' => ' '], $day),
            $club('5'),
            new ImportedListing('6', 'none', ['fr' => []]),
            new ImportedListing('7', 'club', []),
            new ImportedListing('8', 'club', ['fr' => []], createdAt: new DateTimeImmutable('2026-12-30 12:00:01 UTC')),
            $club('9', ['slug' => 'neuf'], new DateTimeImmutable('2026-12-30 12:00:01 UTC')),
            new ImportedListing('10', 'club', ['fr' => []], closedOn: new DateTimeImmutable('2027-01-01')),
            $club('un espace'),
            new ImportedListing('12', 'club', ['fr' => []], closed: true),
            $club('13', ['fields' => ['founded' => 1]]),
            new ImportedListing('14', 'museum', ['fr' => []]),
            new ImportedListing('15', 'club', ['fr' => []], createdAt: new DateTimeImmutable('2026-12-30 12:00:00 UTC')),
        ];
        $report = $this->import(...$first);

        self::assertSame([1, 5, 12, 15], array_keys($report->created));
        self::assertSame([], $report->known);
        self::assertSame([1, 2, 3, 4, 6, 7, 8, 9, 10, 'un espace', 13, 14], array_keys($report->refused));
        self::assertSame('The key is given twice: only the first listing was imported.', $report->refused[1]);
        self::assertStringContainsString('The slug "un" is already the address', $report->refused[2]);
        self::assertSame('An imported listing that is published keeps its address; "fr" has no slug.', $report->refused[4]);
        self::assertSame('The directory has no genre "none".', $report->refused[6]);
        self::assertSame('An imported listing says something in one locale at least.', $report->refused[7]);
        self::assertSame('An imported listing was written and published in the past.', $report->refused[8]);
        self::assertSame('An imported listing was written and published in the past.', $report->refused[9]);
        self::assertSame('A listing closes on a day that has come.', $report->refused[10]);
        self::assertSame('The fields of the listing are refused: founded (required).', $report->refused[14]);
        self::assertSame(4, $this->manager->getRepository(Listing::class)->count());

        $draft = $this->directory->listing($report->created[5]);
        self::assertSame([null, '2026-12-30T12:00:00+00:00', false], [$draft->author(), $draft->createdAt()?->format('c'), $draft->isClosed()]);
        self::assertNull($this->directory->history($report->created[5], 'fr')[0]->publishedAt);
        self::assertSame([true, null], [$this->directory->listing($report->created[12])->isClosed(), $this->directory->listing($report->created[12])->closedOn()]);

        $again = $this->import($first[0], $club('2', ['slug' => 'deux'], $day), $first[5]);
        self::assertSame([2], array_keys($again->created));
        self::assertEquals([1 => $report->created[1], 5 => $report->created[5]], $again->known);
        self::assertSame([], $again->refused);
    }

    public function testTheListingsARelationNamesComeFirst(): void
    {
        $importer = $this->service(ListingImporter::class, ListingImporter::class);
        $report = $this->import(new ImportedListing('m', 'museum', ['fr' => ['excerptTitle' => 'M', 'slug' => 'm', 'fields' => ['founded' => 1902]]], publishedAt: new DateTimeImmutable('2011-06-02')));
        $importer->import([new ImportedListing('c', 'club', ['fr' => ['excerptTitle' => 'C', 'slug' => 'c', 'related' => ['meets_at' => [$report->created['m']->resourceId]]]], publishedAt: new DateTimeImmutable('2011-06-02'))]);

        $related = $this->directory->related($report->created['m'], 'fr');
        self::assertCount(1, $related);
        self::assertSame('C', $related[0]->listings[0]->title());
    }

    public function testTheMemoryOfAnImportStaysBounded(): void
    {
        $held = new ArrayObject();
        $listings = function () use ($held): iterable {
            for ($number = 1; $number <= 2 * ListingImporter::BATCH + 1; ++$number) {
                $held[$number] = \count($this->manager->getUnitOfWork()->getIdentityMap()[Listing::class] ?? []);

                yield new ImportedListing('club:'.$number, 'club', ['fr' => ['excerptTitle' => 'Club '.$number]]);
            }
        };
        $report = $this->service(ListingImporter::class, ListingImporter::class)->import($listings());

        self::assertCount(2 * ListingImporter::BATCH + 1, $report->created);
        self::assertSame([...range(0, ListingImporter::BATCH - 1), ...range(0, ListingImporter::BATCH - 1), 0], array_values($held->getArrayCopy()));
        self::assertSame([], $this->manager->getUnitOfWork()->getIdentityMap()[Listing::class] ?? []);
    }

    public function testTheDatabaseRefusesAKeyImportedTwice(): void
    {
        $this->directory->import(new ImportedListing('1', 'club', ['fr' => ['excerptTitle' => 'A']]));

        $this->expectException(WriteConflict::class);
        $this->directory->import(new ImportedListing('1', 'club', ['fr' => ['excerptTitle' => 'B']]));
    }

    private function import(ImportedListing ...$listings): ImportReport
    {
        return $this->service(ListingImporter::class, ListingImporter::class)->import($listings);
    }
}
