<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use Phil\SearchQuery\Field;
use Phil\SearchQuery\Filter;
use Phil\SearchQuery\Label;
use Phil\SearchQuery\Query;
use Phil\SearchQuery\Selection;
use Phil\SearchQuery\Text;
use Phil\SearchQuery\Value\FilterValue;
use Phil\SearchQuery\Value\TextValue;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class QueryTest extends TestCase
{
    public function testWhatItAsks(): void
    {
        $query = new SearchBox(labels: true)->read('un -deux "trois quatre" tag:a -tag:b type:page [x] -"cinq six"');

        self::assertSame(['un', 'deux', 'trois quatre', 'cinq six'], array_map(static fn (Text $text): string => $text->text, $query->texts()));
        self::assertSame('un trois quatre', $query->plainText());
        self::assertSame(['tag:a', '-tag:b', 'type:page'], array_map(static fn (Filter $filter): string => $filter->write(), $query->filters()));
        self::assertSame(['tag:a', '-tag:b'], array_map(static fn (Filter $filter): string => $filter->write(), $query->filters('tag')));
        self::assertSame([], $query->filters('autre'));
        self::assertSame(['[x]'], array_map(static fn (Label $label): string => $label->write(), $query->labels()));
        self::assertFalse($query->isEmpty());
        self::assertTrue(new Query()->isEmpty());
    }

    public function testAllAtLeastOneAndNone(): void
    {
        $selection = new SearchBox()->read('tag:a tag:b tag:c,d tag:e,f -tag:g,h -tag:i type:page')->selection('tag');
        $texts = static fn (array $values): array => array_map(static fn (FilterValue $value): string => $value->write(), $values);

        self::assertSame(['a', 'b'], $texts($selection->all));
        self::assertSame([['c', 'd'], ['e', 'f']], array_map($texts, $selection->any));
        self::assertSame(['g', 'h', 'i'], $texts($selection->none));
        self::assertFalse($selection->isEmpty());
        self::assertTrue(new Query()->selection('tag')->isEmpty());

        $a = new TextValue('a');

        self::assertFalse(new Selection([$a])->isEmpty());
        self::assertFalse(new Selection(any: [[$a, $a]])->isEmpty());
        self::assertFalse(new Selection(none: [$a])->isEmpty());
    }

    public function testAQueryThatOnlyExcludes(): void
    {
        $box = new SearchBox();

        self::assertTrue($box->read('-a -tag:b')->onlyExcludes());
        self::assertTrue($box->read('-a sort:date')->onlyExcludes());
        self::assertFalse($box->read('-a b')->onlyExcludes());
        self::assertFalse($box->read('-a tag:b')->onlyExcludes());
        self::assertFalse($box->read('sort:date')->onlyExcludes());
        self::assertFalse($box->read('')->onlyExcludes());
    }

    public function testARemarkLeavesTheQueryComplete(): void
    {
        $box = new SearchBox(labels: true);

        self::assertTrue($box->read('dés')->isComplete());
        self::assertTrue($box->read('"dés [a tyqe:page')->isComplete());
        self::assertCount(3, $box->read('"dés [a tyqe:page')->problems);
        self::assertFalse($box->read('"dés type:x')->isComplete());
    }

    public function testTheValueOfAnOption(): void
    {
        $box = new SearchBox();

        self::assertEquals(new TextValue('title'), $box->read('dés sort:title')->option('sort'));
        self::assertNull($box->read('dés')->option('sort'));
    }

    public function testAClauseIsAdded(): void
    {
        $query = new SearchBox()->read('"dés type:x tag:a');
        $more = $query->with(new Filter(Field::text('tag'), [new TextValue('b')]))->with(Text::phrase('jeu solo'));

        self::assertSame('dés tag:a tag:b "jeu solo"', (string) $more);
        self::assertSame([], $more->problems);
        self::assertSame('dés tag:a', (string) $query);
    }

    public function testAnOptionReplacesTheOneGiven(): void
    {
        $box = new SearchBox();
        $sort = $box->read('sort:title')->filters('sort')[0];
        $query = $box->read('sort:date dés tag:a')->with($sort);

        self::assertSame('dés tag:a sort:title', (string) $query);
        self::assertSame([0, 1, 2], array_keys($query->clauses));
        self::assertSame([], $box->problems((string) $query));
    }

    public function testOnlyTheClauseGivenIsRemoved(): void
    {
        $query = new SearchBox()->read('type:x tag:a dés tag:a');
        $less = $query->without($query->clauses[0]);

        self::assertSame('dés tag:a', (string) $less);
        self::assertSame([0, 1], array_keys($less->clauses));
        self::assertSame([], $less->problems);
        self::assertSame('tag:a dés tag:a', (string) $query->without(Text::word('dés')));
    }
}
