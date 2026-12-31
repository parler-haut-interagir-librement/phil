<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Unit;

use Phil\ContentBundle\Domain\Content\DimensionContent;
use Phil\ContentBundle\Domain\Dimension\DimensionKey;
use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Capability\GenreDataPipeline;
use Phil\DirectoryBundle\Application\Contract\GenreCategories;
use Phil\DirectoryBundle\Application\Contract\GenreFields;
use Phil\DirectoryBundle\Application\Genre;
use Phil\DirectoryBundle\Application\GenreData;
use Phil\DirectoryBundle\Application\ListingCategory;
use Phil\DirectoryBundle\Domain\Capability\GenreDataTrait;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;
use Phil\DirectoryBundle\Infrastructure\OpeningHours\LibraryGenreHours;
use Phil\LocaleDimensions\Version;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(GenreData::class)]
#[CoversClass(GenreDataPipeline::class)]
#[CoversTrait(GenreDataTrait::class)]
final class GenreDataTest extends TestCase
{
    private const array HOURS = ['timezone' => 'America/Toronto', 'week' => [1 => '09:00-17:00'], 'specials' => []];

    public function testTheDataIsMappedMergedAndNormalized(): void
    {
        $shared = $this->row();
        $localized = $this->row();
        $target = $this->row();
        $pipeline = new GenreDataPipeline();
        $empty = ['fields' => [], 'categories' => [], 'openingHours' => null];
        $data = ['fields' => ['founded' => 1902], 'categories' => ['a', 'b'], 'openingHours' => self::HOURS];
        self::assertSame($empty, $pipeline->normalize($shared));

        $pipeline->map($shared, $localized, ['fields' => ['founded' => 1902, 3 => 'x']] + $data);
        self::assertSame([$data, $empty], [$pipeline->normalize($shared), $pipeline->normalize($localized)]);

        $pipeline->merge($target, $shared);
        self::assertSame($data, $pipeline->normalize($target));
        $pipeline->merge($target, $localized);
        self::assertSame($data, $pipeline->normalize($target));

        $pipeline->map($shared, $localized, []);
        self::assertSame($data, $pipeline->normalize($shared));
        $pipeline->map($shared, $localized, ['fields' => null, 'categories' => null, 'openingHours' => null]);
        self::assertSame($empty, $pipeline->normalize($shared));
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('refused')]
    public function testDataIsRefused(string $message, Genre $genre, array $data): void
    {
        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains($message);
        new GenreData()->checked($genre, $data, false);
    }

    /**
     * @return iterable<string, array{string, Genre, array<string, mixed>}>
     */
    public static function refused(): iterable
    {
        $all = new Genre('shop', 'shops', 'Shops', 'shop', 'shops', true);
        $none = new Genre('club', 'clubs', 'Clubs');

        yield 'text' => ['"fields" is an array.', $none, ['fields' => 'x']];
        yield 'no fields' => ['The listings of the genre "club" have no fields of its own.', $none, ['fields' => ['a' => 1]]];
        yield 'no categories' => ['The listings of the genre "club" have no categories.', $none, ['categories' => ['a']]];
        yield 'no hours' => ['The listings of the genre "club" have no opening hours.', $none, ['openingHours' => self::HOURS]];
        yield 'a category that is no name' => ['A category is named by its key or its identifier.', $all, ['categories' => [3]]];
        yield 'fields not installed' => ['The fields of the genre "shop" need phil/custom-fields-bundle.', $all, ['fields' => []]];
        yield 'categories not installed' => ['The categories of the genre "shop" need phil/taxonomy-bundle.', $all, ['categories' => ['a']]];
        yield 'hours not installed' => ['The opening hours of the genre "shop" need phil/opening-hours-bundle.', $all, ['openingHours' => self::HOURS]];
    }

    public function testAGenreThatAddsNothingLeavesTheDataAsItIsAndShowsNothing(): void
    {
        $genre = new Genre('club', 'clubs', 'Clubs');
        $data = new GenreData(hours: new LibraryGenreHours());
        $stored = ['fields' => ['a' => 1], 'categories' => ['a'], 'openingHours' => self::HOURS];
        $reference = ContentReference::of('listing', 'a');

        self::assertSame(['excerptTitle' => 'A', 'fields' => null], $data->checked($genre, ['excerptTitle' => 'A', 'fields' => null], true));
        self::assertSame([[], null, [], [], null], [$data->fields($genre, $stored), $data->hours($genre, $stored), $data->categories($genre, $reference, $stored, 'fr'), $data->allCategories($genre, 'fr'), $data->listingsIn($genre, 'a')]);

        $open = new Genre('shop', 'shops', 'Shops', openingHours: true);
        self::assertSame(['openingHours' => self::HOURS], $data->checked($open, ['openingHours' => self::HOURS], true));
        self::assertNotNull($data->hours($open, $stored));
        self::assertNull($data->hours($open, ['openingHours' => null]));
        // Without the bundle that names them, what is stored is not shown.
        $all = new Genre('shop', 'shops', 'Shops', 'shop', 'shops');
        self::assertSame([[], [], [], null], [$data->fields($all, $stored), $data->categories($all, $reference, $stored, 'fr'), $data->allCategories($all, 'fr'), $data->listingsIn($all, 'a')]);
    }

    public function testWhatTheBundlesSayIsStoredAndShown(): void
    {
        $value = new stdClass();
        $category = new ListingCategory('id-a', 'a', 'A', 0);
        $fields = self::createStub(GenreFields::class);
        $fields->method('stored')->willReturn(['founded' => 1902]);
        $fields->method('shown')->willReturn([$value]);
        $categories = $this->createMock(GenreCategories::class);
        $categories->expects(self::once())->method('identifiers')->with('shops', self::identicalTo(['a']))->willReturn(['id-a']);
        $categories->expects(self::once())->method('of')->with('shops', self::anything(), self::identicalTo(['id-a']), 'fr')->willReturn([$category]);
        $categories->expects(self::once())->method('all')->with('shops', 'fr')->willReturn([$category]);
        $categories->expects(self::once())->method('listingsIn')->with('shops', 'a')->willReturn(['x']);
        $data = new GenreData($fields, $categories);
        $genre = new Genre('shop', 'shops', 'Shops', 'shop', 'shops', true);
        $reference = ContentReference::of('listing', 'x');
        $stored = ['fields' => ['founded' => 1902], 'categories' => ['id-a']];

        self::assertSame($stored, $data->checked($genre, ['fields' => ['founded' => '1902'], 'categories' => [4 => 'a']], false));
        self::assertSame([$value], $data->fields($genre, $stored));
        self::assertSame([$category], $data->categories($genre, $reference, ['categories' => [2 => 3, 5 => 'id-a']], 'fr'));
        self::assertSame([$category], $data->allCategories($genre, 'fr'));
        self::assertSame(['x'], $data->listingsIn($genre, 'a'));
        self::assertNull($data->hours($genre, ['openingHours' => self::HOURS]));

        // Nothing stored, nothing asked; a genre without them neither.
        self::assertSame([[], []], [$data->fields($genre, []), $data->categories($genre, $reference, [], 'fr')]);
        $none = new Genre('club', 'clubs', 'Clubs');
        self::assertSame([[], []], [$data->fields($none, $stored), $data->categories($none, $reference, $stored, 'fr')]);
    }

    public function testARowThatHoldsNoGenreDataIsLeftAlone(): void
    {
        $row = $this->row();
        $other = self::createStub(DimensionContent::class);
        $pipeline = new GenreDataPipeline();
        $pipeline->merge($row, $other);
        $pipeline->merge($other, $row);
        self::assertSame(['fields' => [], 'categories' => [], 'openingHours' => null], $pipeline->normalize($row));
        self::assertSame([], $pipeline->normalize($other));
    }

    private function row(): ListingDimension
    {
        return new ListingDimension(new Listing(), DimensionKey::unlocalized(Stage::Draft, Version::first()));
    }
}
