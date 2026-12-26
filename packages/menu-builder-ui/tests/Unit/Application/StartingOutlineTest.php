<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Application;

use Closure;
use Override;
use Phil\MenuBuilderUi\Application\Contract\DestinationProvider;
use Phil\MenuBuilderUi\Application\Destinations;
use Phil\MenuBuilderUi\Application\FixedDestinations;
use Phil\MenuBuilderUi\Application\OutlineItems;
use Phil\MenuBuilderUi\Application\StartingOutline;
use Phil\MenuBuilderUi\Application\StoredMenu;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBuilderUi\Tests\Unit\MemoryOutlines;
use Phil\MenuBundle\Application\MenuBuilder;
use Phil\MenuBundle\Application\MenuContext;
use Phil\MenuBundle\Domain\Menu;
use Phil\MenuBundle\Domain\MenuItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

#[CoversClass(StartingOutline::class)]
final class StartingOutlineTest extends TestCase
{
    public function testTheDefaultMenuKeepsItsPlacesItsLinksAndItsLabels(): void
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['menu.home' => 'Home'], 'en', 'menus');
        $translator->addResource('array', ['menu.home' => 'Accueil'], 'fr', 'menus');

        $menu = Menu::of('default', [
            MenuItem::of('home', 'menu.home')->withRoute('app_home')->withChildren(MenuItem::of('more', 'More')->withUrl('/elsewhere')),
            MenuItem::of('help', 'Help')->withRoute('app_page', ['id' => 12]),
        ], 'menus');

        $outline = $this->starting($translator)->of($this->menu($menu));

        self::assertSame([
            [0, ['en' => 'Home', 'fr' => 'Accueil'], 'home'],
            [1, ['en' => 'More', 'fr' => 'More'], null],
            [0, ['en' => 'Help', 'fr' => 'Help'], 'help'],
        ], $this->described($outline));
        self::assertSame(['en' => 'menu.home', 'fr' => 'menu.home'], $this->starting()->of($this->menu($menu))->entries[0]->labels);
        self::assertSame(['en' => 'menu.home', 'fr' => 'menu.home'], $this->starting($translator)->of($this->menu(Menu::of('default', $menu->items)))->entries[0]->labels);
    }

    public function testAnItemOfOneLanguageStaysUnderItsParent(): void
    {
        $menu = $this->menu($this->builder(static fn (?string $locale): array => 'fr' === $locale
            ? [MenuItem::of('a', 'A fr')->withChildren(MenuItem::of('x', 'X fr')), MenuItem::of('b', 'B fr')->withChildren(MenuItem::of('x', 'X2 fr'))]
            : [MenuItem::of('a', 'A en'), MenuItem::of('b', 'B en')]));

        self::assertSame([
            [0, ['en' => 'A en', 'fr' => 'A fr'], null],
            [1, ['fr' => 'X fr'], null],
            [0, ['en' => 'B en', 'fr' => 'B fr'], null],
            [1, ['fr' => 'X2 fr'], null],
        ], $this->described($this->starting()->of($menu)));
    }

    public function testTheItemOfTheFirstLanguageGivesTheLink(): void
    {
        $menu = $this->menu($this->builder(static fn (?string $locale): array => [MenuItem::of('a', 'A')->withRoute('fr' === $locale ? 'app_other' : 'app_home')]));

        self::assertSame('home', $this->starting()->of($menu)->entries[0]->destination);
    }

    public function testTheDestinationsAreAskedInTheFirstLanguageAndOnlyWhenNeeded(): void
    {
        $provider = $this->createMock(DestinationProvider::class);
        $provider->expects($this->once())->method('offer')->with('', 'fr', 501)->willReturn([]);
        $starting = new StartingOutline(new Destinations([$provider]), ['fr', 'de']);

        $starting->of($this->menu(null));
        $starting->of($this->menu(Menu::of('default', [MenuItem::of('a', 'A')])));
    }

    public function testTheDepthOfEachItemIsKept(): void
    {
        $items = [MenuItem::of('a', 'A')->withChildren(MenuItem::of('b', 'B')->withChildren(MenuItem::of('c', 'C')), MenuItem::of('d', 'D'))];

        self::assertSame([0, 1, 2, 1], array_column($this->starting()->of($this->menu(Menu::of('default', $items), 5))->entries, 'depth'));
    }

    public function testTooManyLevelsAreBroughtBack(): void
    {
        $item = MenuItem::of('g', 'G');

        foreach (['f', 'e', 'd', 'c', 'b', 'a'] as $key) {
            $item = MenuItem::of($key, strtoupper($key))->withChildren($item);
        }

        self::assertSame([0, 1, 2, 3, 4, 4, 4], array_column($this->starting()->of($this->menu(Menu::of('default', [$item]), 5))->entries, 'depth'));
        self::assertSame([0, 1, 1, 1, 1, 1, 1], array_column($this->starting()->of($this->menu(Menu::of('default', [$item])))->entries, 'depth'));
    }

    public function testALongLabelIsCut(): void
    {
        $outline = $this->starting()->of($this->menu(Menu::of('default', [MenuItem::of('a', str_repeat('é', 201))])));

        self::assertSame(str_repeat('é', 200), $outline->entries[0]->labels['en']);
    }

    public function testADefaultOfMoreThanTwoHundredEntriesIsNotTakenUp(): void
    {
        $items = array_map(static fn (int $number): MenuItem => MenuItem::of('i'.$number, 'I'), range(1, 200));

        self::assertCount(200, $this->starting()->of($this->menu(Menu::of('default', $items)))->entries);
        self::assertSame([], $this->starting()->of($this->menu(Menu::of('default', [...$items, MenuItem::of('more', 'M')])))->entries);
    }

    public function testNoDefaultIsNoEntry(): void
    {
        self::assertSame([], $this->starting()->of($this->menu(null))->entries);
    }

    public function testTheFirstFiveHundredDestinationsAreCompared(): void
    {
        $pages = [];

        for ($number = 1; $number <= 501; ++$number) {
            $pages['p'.$number] = ['title' => 'P', 'route' => 'app_'.$number];
        }

        $starting = new StartingOutline(new Destinations([new FixedDestinations($pages)]));
        $menu = $this->menu(Menu::of('default', [MenuItem::of('a', 'A')->withRoute('app_500'), MenuItem::of('b', 'B')->withRoute('app_501')]));

        self::assertSame([[0, ['en' => 'A'], 'p500'], [0, ['en' => 'B'], null]], $this->described($starting->of($menu)));
    }

    /**
     * @return list<array{int, array<string, string>, string|null}>
     */
    private function described(MenuOutline $outline): array
    {
        return array_map(static fn (OutlineEntry $entry): array => [$entry->depth, $entry->labels, $entry->destination], $outline->entries);
    }

    private function starting(?Translator $translator = null): StartingOutline
    {
        return new StartingOutline(new Destinations([new FixedDestinations([
            'home' => ['title' => 'Home', 'route' => 'app_home'],
            'help' => ['title' => 'Help', 'route' => 'app_page', 'parameters' => ['id' => '12']],
        ])]), ['en', 'fr'], $translator);
    }

    private function menu(Menu|MenuBuilder|null $default, int $levels = 2): StoredMenu
    {
        return new StoredMenu('main', 'Main', new MemoryOutlines(), new OutlineItems(new Destinations()), $levels, $default);
    }

    /**
     * @param Closure(string|null): list<MenuItem> $items
     */
    private function builder(Closure $items): MenuBuilder
    {
        return new readonly class($items) implements MenuBuilder {
            /**
             * @param Closure(string|null): list<MenuItem> $items
             */
            public function __construct(
                private Closure $items,
            ) {
            }

            #[Override]
            public function name(): string
            {
                return 'default';
            }

            #[Override]
            public function build(MenuContext $context): Menu
            {
                return Menu::of($this->name(), ($this->items)($context->locale));
            }
        };
    }
}
