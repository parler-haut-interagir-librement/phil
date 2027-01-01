<?php

declare(strict_types=1);

namespace Phil\Citations\Tests\Unit;

use Phil\Citations\Exception\InvalidReference;
use Phil\Citations\Exception\UnknownReference;
use Phil\Citations\Internal\Creators;
use Phil\Citations\Model\CslDate;
use Phil\Citations\Model\ItemType;
use Phil\Citations\Model\Name;
use Phil\Citations\Model\Reference;
use Phil\Citations\ReferenceList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReferenceList::class)]
#[CoversClass(Creators::class)]
#[CoversClass(UnknownReference::class)]
final class ReferenceListTest extends TestCase
{
    public function testDuplicatesByDoiAreOne(): void
    {
        $first = self::reference('a', 'Title', doi: '10.1000/X');
        $list = new ReferenceList([
            $first,
            self::reference('b', 'Other title', doi: 'https://doi.org/10.1000/x'),
            self::reference('c', 'Third', doi: 'doi:10.1000/x'),
            self::reference('d', 'Fourth', doi: 'http://dx.doi.org/10.1000/x'),
            self::reference('e', 'Fifth', doi: '10.1000/y'),
        ]);

        self::assertSame($first, $list->get('b'));
        self::assertSame($first, $list->get('c'));
        self::assertSame($first, $list->get('d'));
        self::assertSame(['a', 'e'], array_map(static fn (Reference $reference): string => $reference->id, $list->all()));
        self::assertTrue($list->has('d'));
        self::assertFalse($list->has('z'));
    }

    public function testDuplicatesByTitleYearAndAuthorAreOne(): void
    {
        $list = new ReferenceList([
            self::reference('a', 'Café: A Study', 2020, 'Émile'),
            self::reference('b', 'cafe — a study', 2020, 'emile'),
            self::reference('c', 'Café: A Study', 2021, 'Émile'),
            self::reference('d', 'Café: A Study', 2020, 'Zola'),
            self::reference('e', 'Café: A Study', 2020, editor: 'Émile'),
            self::reference('f', '', 2020, 'Émile'),
            self::reference('g', '', 2020, 'Émile'),
            self::reference('h', '…', 2020, 'Émile'),
            self::reference('i', '東京', 2020, 'Émile'),
            self::reference('j', '東京 2', 2020, 'Émile'),
        ]);

        self::assertSame('a', $list->get('b')->id);
        self::assertSame('a', $list->get('e')->id);
        self::assertSame(['a', 'c', 'd', 'f', 'g', 'h', 'i', 'j'], array_map(static fn (Reference $reference): string => $reference->id, $list->all()));
    }

    public function testTheSameReferenceTwiceIsKeptOnce(): void
    {
        $list = new ReferenceList([self::reference('a', 'T'), self::reference('a', 'T'), self::reference('b', 'T'), self::reference('b', 'T')]);

        self::assertCount(1, $list->all());
        self::assertSame('a', $list->get('b')->id);
    }

    public function testTwoReferencesUnderOneIdAreRefused(): void
    {
        $this->expectExceptionObject(InvalidReference::because('two different references share the id "a": "T" and "U"'));

        new ReferenceList([self::reference('a', 'T'), self::reference('a', 'U')]);
    }

    /**
     * `b` duplicates `a`: a third work under the id `b` would disappear, and citing `b` would give `a`.
     */
    public function testAnotherReferenceUnderTheIdOfADuplicateIsRefused(): void
    {
        $this->expectExceptionObject(InvalidReference::because('two different references share the id "b": "T" and "Changed"'));

        new ReferenceList([self::reference('a', 'T'), self::reference('b', 'T'), self::reference('b', 'Changed')]);
    }

    #[DataProvider('differences')]
    public function testARefusalTellsTheTwoReferencesApart(Reference $first, Reference $second, string $named): void
    {
        $this->expectExceptionObject(InvalidReference::because('two different references share the id "a": '.$named));

        new ReferenceList([$first, $second]);
    }

    /**
     * @return iterable<string, array{Reference, Reference, string}>
     */
    public static function differences(): iterable
    {
        yield 'by year' => [self::reference('a', 'T', 1985), self::reference('a', 'T', 1986), '"T" (1985) and "T" (1986)'];
        yield 'by title, in two years' => [self::reference('a', 'T', 1985), self::reference('a', 'U', 1986), '"T" and "U"'];
        yield 'by year, of two authors' => [self::reference('a', 'T', 1985, 'Lee'), self::reference('a', 'T', 1986, 'Roy'), '"T" (1985) and "T" (1986)'];
        yield 'by author' => [self::reference('a', 'T', 1985, 'Lee'), self::reference('a', 'T', 1985, 'Roy'), '"T" (1985, Lee) and "T" (1985, Roy)'];
        yield 'by author, without a year' => [self::reference('a', 'T', author: 'Lee'), self::reference('a', 'T'), '"T" (Lee) and "T"'];
        yield 'by nothing it names' => [self::reference('a', 'T', 1985, 'Lee', doi: '10.1/a'), self::reference('a', 'T', 1985, 'Lee', doi: '10.1/b'), '"T" and "T"'];
        yield 'without a title' => [self::reference('a', ''), self::reference('a', "\nUn\ntitre"), 'an untitled reference and "Un titre"'];
        yield 'by a long title' => [self::reference('a', str_repeat('é', 121)), self::reference('a', str_repeat('e', 120)), '"'.str_repeat('é', 119).'…" and "'.str_repeat('e', 120).'"'];
    }

    public function testAnUnknownIdIsRefused(): void
    {
        $this->expectExceptionObject(UnknownReference::id('z'));

        new ReferenceList([])->get('z');
    }

    public function testTheMessage(): void
    {
        self::assertSame('No reference has the id "z".', UnknownReference::id('z')->getMessage());
    }

    private static function reference(string $id, string $title, ?int $year = null, ?string $author = null, ?string $editor = null, ?string $doi = null): Reference
    {
        return new Reference(
            $id,
            ItemType::Book,
            array_filter(['author' => null === $author ? [] : [new Name($author)], 'editor' => null === $editor ? [] : [new Name($editor)]], static fn (array $names): bool => [] !== $names),
            null === $year ? [] : ['issued' => CslDate::year($year)],
            array_filter(['title' => $title, 'DOI' => (string) $doi], static fn (string $value): bool => '' !== $value),
        );
    }
}
