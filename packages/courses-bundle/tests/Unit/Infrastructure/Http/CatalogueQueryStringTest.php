<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Unit\Infrastructure\Http;

use Phil\CoursesBundle\Application\Catalogue\CatalogueQuery;
use Phil\CoursesBundle\Domain\Catalogue\CatalogueSort;
use Phil\CoursesBundle\Domain\Catalogue\PriceFilter;
use Phil\CoursesBundle\Infrastructure\Http\CatalogueQueryString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

/**
 * The query string of a catalogue page read as `#[MapQueryString]` reads it: the denormalizers FrameworkBundle
 * registers, the format and the context the argument resolver gives, with `skip_invalid_attributes`.
 */
#[CoversClass(CatalogueQueryString::class)]
final class CatalogueQueryStringTest extends TestCase
{
    public function testAQueryIsReadFromTheQueryString(): void
    {
        $query = $this->read(['q' => '  weld  ', 'tag' => ' Safety ', 'price' => 'paid', 'sort' => 'newest', 'page' => '3'], 'fr_CA');
        self::assertSame(['weld', 'safety', PriceFilter::Paid, CatalogueSort::Newest, 'fr-ca', 3], [$query->text, $query->tag, $query->price, $query->sort, $query->language, $query->page]);
        self::assertSame(['q' => 'weld', 'tag' => 'safety', 'price' => 'paid', 'sort' => 'newest', 'page' => '3'], $query->parameters());
        self::assertSame(1_000, $this->read(['page' => '1000'])->page);
        self::assertSame(2, $this->read(['page' => '02'])->page);
        self::assertNull(new CatalogueQueryString()->query()->language);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, int}>
     */
    public static function strangeQueries(): iterable
    {
        yield 'nothing' => [[], 1];
        yield 'arrays' => [['q' => ['weld'], 'tag' => ['a'], 'price' => ['paid'], 'sort' => ['title'], 'page' => ['2']], 1];
        yield 'unknown values' => [['q' => '   ', 'tag' => '-x', 'price' => 'cheap', 'sort' => 'random', 'page' => 'two'], 1];
        yield 'page empty' => [['page' => ''], 1];
        yield 'page zero' => [['page' => '0'], 1];
        yield 'page negative' => [['page' => '-3'], 1];
        yield 'page with a line after' => [['page' => "2\n"], 1];
        yield 'page past the bound' => [['page' => '99999'], CatalogueQuery::MAX_PAGE];
        yield 'page past an integer' => [['page' => '99999999999999999999'], CatalogueQuery::MAX_PAGE];
    }

    /**
     * @param array<array-key, mixed> $query
     */
    #[DataProvider('strangeQueries')]
    public function testWhatAQueryStringDoesNotSayReadsAsTheDefault(array $query, int $page): void
    {
        $read = $this->read($query, 'not a language');
        self::assertSame([null, null, PriceFilter::Any, CatalogueSort::Placed, null, $page], [$read->text, $read->tag, $read->price, $read->sort, $read->language, $read->page]);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function read(array $query, ?string $language = null): CatalogueQuery
    {
        $serializer = new Serializer([new BackedEnumNormalizer(), new ObjectNormalizer(propertyTypeExtractor: new ReflectionExtractor())]);
        self::assertInstanceOf(DenormalizerInterface::class, $serializer);
        $read = $serializer->denormalize($query, CatalogueQueryString::class, 'csv', [
            AbstractNormalizer::SKIP_INVALID_ATTRIBUTES => true,
            DenormalizerInterface::COLLECT_DENORMALIZATION_ERRORS => true,
            AbstractNormalizer::FILTER_BOOL => true,
        ]);
        self::assertInstanceOf(CatalogueQueryString::class, $read);

        return $read->query($language);
    }
}
