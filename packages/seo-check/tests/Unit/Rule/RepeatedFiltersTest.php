<?php

declare(strict_types=1);

namespace Phil\SeoCheck\Tests\Unit\Rule;

use Phil\SeoCheck\Rule\RepeatedFilters;
use Phil\SeoCheck\Tests\Support\Pages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(RepeatedFilters::class)]
final class RepeatedFiltersTest extends RuleTestCase
{
    public function testACompliantPageRepeatsNoFilter(): void
    {
        self::assertSame('repeated-filters', new RepeatedFilters()->name());
        self::assertSame([], self::lines(new RepeatedFilters(), Pages::checked(Pages::html())));
    }

    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function queries(): iterable
    {
        yield 'no query' => [null, null];
        yield 'an empty query' => ['', null];
        yield 'two values of one filter' => ['genre=jdr&genre=sf', null];
        yield 'one value under two filters' => ['genre=jdr&year=jdr', null];
        yield 'a value repeated' => ['genre=jdr&year=2026&genre=jdr', 'genre=jdr'];
        yield 'the first repetition' => ['a=1&b=2&b=2&a=1', 'b=2'];
        yield 'brackets, indexed or not' => ['filter%5Bgenre%5D%5B%5D=jdr&filter[genre][0]=jdr', 'filter[genre]=jdr'];
        yield 'a bracket inside the name stays' => ['filter[genre][]=jdr&filter[year][]=jdr', null];
        yield 'encoded alike' => ['q=jeu+de+r%C3%B4le&q=jeu%20de%20rôle', 'q=jeu de rôle'];
        yield 'without a value' => ['draft&draft', 'draft='];
        yield 'empty pairs skipped' => ['&&a=1&&a=1', 'a=1'];
        yield 'a value holding =' => ['a=b=c&a=b=c', 'a=b=c'];
        yield 'an equal sign apart' => ['a=b=c&a=b', null];
    }

    #[DataProvider('queries')]
    public function testTheFirstParameterGivenTwiceWithItsValueIsFound(?string $query, ?string $expected): void
    {
        self::assertSame($expected, RepeatedFilters::repeated($query));
    }

    public function testARenderingThatAnswersARepeatedFilterWithASuccessIsAnError(): void
    {
        $page = Pages::checked('', others: [
            Pages::rendered('', 'https://example.org/fr/games?genre=jdr&genre=jdr', 404),
            Pages::rendered('', 'https://example.org/fr/games?genre=sf&genre=sf', 300),
            Pages::rendered('', 'https://example.org/fr/games?genre=fantasy&genre=fantasy', 299),
            Pages::rendered('', 'https://example.org/fr/games?genre=sf&year=2026'),
        ], primary: Pages::rendered('', 'https://example.org/fr/games?genre=dés&genre=dés'));

        self::assertSame([
            'error repeated-filters.address (status=200, path=/fr/games?genre=d%C3%A9s&genre=d%C3%A9s, filter=genre=dés) @ /fr/games?genre=d%C3%A9s&genre=d%C3%A9s',
            'error repeated-filters.address (status=299, path=/fr/games?genre=fantasy&genre=fantasy, filter=genre=fantasy) @ /fr/games?genre=fantasy&genre=fantasy',
        ], self::lines(new RepeatedFilters(), $page));
    }

    public function testALinkToARepeatedFilterIsAWarning(): void
    {
        $body = '<a href="?genre=jdr&amp;genre=jdr">Jeux de rôle</a>'
            .'<a href="/fr/games?genre=jdr&amp;genre=sf">Deux genres</a>'
            .'<a>Ancre</a>'
            .'<a href="https://[bad">Cassé</a>'
            .'<a href="https://example.com/x?tag=a&amp;tag=a">Ailleurs</a>';

        self::assertSame([
            'warning repeated-filters.link (href=?genre=jdr&genre=jdr, text=Jeux de rôle, filter=genre=jdr) @ ?genre=jdr&genre=jdr',
            'warning repeated-filters.link (href=https://example.com/x?tag=a&tag=a, text=Ailleurs, filter=tag=a) @ https://example.com/x?tag=a&tag=a',
        ], self::lines(new RepeatedFilters(), Pages::checked(Pages::html(body: $body))));
    }
}
