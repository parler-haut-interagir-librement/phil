<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Application;

use Phil\MenuBuilderUi\Application\FixedDestinations;
use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\Destination;
use Phil\MenuBundle\Domain\MenuItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

#[CoversClass(FixedDestinations::class)]
final class FixedDestinationsTest extends TestCase
{
    public function testAPageHasItsRouteAndAnAccountItsAddress(): void
    {
        $found = $this->list(new FixedDestinations([
            'help' => ['title' => 'Help', 'route' => 'app_page', 'parameters' => ['slug' => 'help']],
            12 => ['title' => 'Mastodon', 'url' => 'https://social.example/@site', 'group' => 'Elsewhere'],
            'gone' => ['title' => 'Gone', 'route' => 'app_gone'],
        ])->find(['12', 'help', 'unknown'], 'en'));

        self::assertEquals([
            Destination::route('help', 'Help', 'app_page', ['slug' => 'help']),
            Destination::url('12', 'Mastodon', 'https://social.example/@site', 'Elsewhere'),
        ], $found);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function searches(): iterable
    {
        yield 'everything' => ['', ['events', 'home']];
        yield 'without accents' => ['evenement', ['events']];
        yield 'with an accent too many' => ['accuèil', ['home']];
        yield 'in capitals' => ['ÉVÉ', ['events']];
        yield 'none' => ['zzz', []];
        yield 'accents alone' => ["\u{0301}", ['events', 'home']];
    }

    /**
     * @param list<string> $ids
     */
    #[DataProvider('searches')]
    public function testASearchIgnoresCaseAndAccents(string $search, array $ids): void
    {
        $destinations = new FixedDestinations(['events' => ['title' => 'Nos ÉVÉNEMENTS', 'route' => 'a'], 'home' => ['title' => 'Accueil', 'route' => 'b']]);

        self::assertSame($ids, array_column($this->list($destinations->offer($search, 'fr', 10)), 'id'));
    }

    public function testTitlesAndGroupsAreTranslated(): void
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['page.home' => 'Accueil', 'group.site' => 'Le site'], 'fr', 'menus');

        $written = ['home' => ['title' => 'page.home', 'route' => 'app_home', 'group' => 'group.site']];

        $translated = $this->list(new FixedDestinations($written, $translator, 'menus')->offer('accueil', 'fr', 10));
        self::assertSame([['Accueil', 'Le site']], array_map(static fn (Destination $destination): array => [$destination->title, $destination->group], $translated));

        self::assertSame(['page.home'], array_column($this->list(new FixedDestinations($written, $translator)->offer('', 'fr', 10)), 'title'));
        self::assertSame(['page.home'], array_column($this->list(new FixedDestinations($written, null, 'menus')->offer('', 'fr', 10)), 'title'));
    }

    public function testThisMachineIsAcceptedOnlyWhenAsked(): void
    {
        $written = ['dev' => ['title' => 'Dev', 'url' => 'http://localhost/a']];
        $found = $this->list(new FixedDestinations($written, allowLocalhost: true)->find(['dev'], 'en'));
        self::assertSame('http://localhost/a', $found[0]->applyTo(MenuItem::of('a', 'A'))->url);

        $this->expectException(InvalidOutline::class);
        $this->list(new FixedDestinations($written)->find(['dev'], 'en'));
    }

    /**
     * @return iterable<string, array{array{title: string, route?: string, url?: string}}>
     */
    public static function unclear(): iterable
    {
        yield 'both' => [['title' => 'A', 'route' => 'app_a', 'url' => '/a']];
        yield 'neither' => [['title' => 'A']];
    }

    /**
     * @param array{title: string, route?: string, url?: string} $destination
     */
    #[DataProvider('unclear')]
    public function testADestinationHasARouteOrAnAddress(array $destination): void
    {
        $this->expectExceptionObject(InvalidOutline::because('The destination "a" has a route or a url, one of them.'));
        new FixedDestinations(['a' => $destination]);
    }

    /**
     * @param iterable<Destination> $destinations
     *
     * @return list<Destination>
     */
    private function list(iterable $destinations): array
    {
        return iterator_to_array($destinations, false);
    }
}
