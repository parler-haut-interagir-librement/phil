<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Application;

use Phil\MenuBuilderUi\Application\Destinations;
use Phil\MenuBuilderUi\Application\FixedDestinations;
use Phil\MenuBuilderUi\Application\OutlineItems;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBundle\Domain\MenuItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OutlineItems::class)]
final class OutlineItemsTest extends TestCase
{
    public function testTheItemsKeepTheirOrderOnFiveLevels(): void
    {
        self::assertSame('A(B(C D(E(F))) G) H', $this->shown('a0 b1 c2 d2 e3 f4 g1 h0'));
        self::assertSame('A B C', $this->shown('a0 b0 c0'));
        self::assertSame('', $this->shown(''));
    }

    public function testTheLabelIsTheVisitorsOrOneOfTheConfiguredLanguages(): void
    {
        $outline = MenuOutline::of(OutlineEntry::of('a', ['de' => 'Start', 'en' => 'Home', 'fr' => 'Accueil'], 'home'));
        $items = new OutlineItems($this->destinations(), ['en', 'fr']);

        self::assertSame('Accueil', $items->of($outline, 'fr_CA')[0]->label);
        self::assertSame('Home', $items->of($outline, 'es')[0]->label);
        self::assertSame('Home', $items->of($outline, null)[0]->label);
        self::assertSame('Home', new OutlineItems($this->destinations())->of($outline, null)[0]->label);
    }

    public function testAnEntryLeadsToItsDestination(): void
    {
        $item = new OutlineItems($this->destinations())->of(MenuOutline::of(OutlineEntry::of('a', ['en' => 'A'], 'home')), 'en')[0];

        self::assertEquals(MenuItem::of('a', 'A')->withRoute('app_home'), $item);
    }

    public function testAnEntryThatLeadsNowhereIsATitleOrIsNotShown(): void
    {
        $gone = OutlineEntry::of('a', ['en' => 'Gone'], 'gone');
        $child = OutlineEntry::of('b', ['en' => 'Home'], 'home', 1);
        $items = new OutlineItems($this->destinations());

        self::assertEquals([MenuItem::of('a', 'Gone')->withChildren(MenuItem::of('b', 'Home')->withRoute('app_home'))], $items->of(MenuOutline::of($gone, $child), 'en'));
        self::assertSame([], $items->of(MenuOutline::of($gone, OutlineEntry::of('b', ['en' => 'Nowhere'], depth: 1)), 'en'));
    }

    public function testWhatIsUnderAnEntryWithoutALabelTakesItsPlace(): void
    {
        $outline = MenuOutline::of(
            OutlineEntry::of('a', ['en' => 'A'], 'home'),
            OutlineEntry::of('b'),
            OutlineEntry::of('c', ['en' => 'C'], 'home', 1),
            OutlineEntry::of('d', ['en' => 'D'], 'home', 1),
            OutlineEntry::of('e', ['en' => 'E'], 'home'),
        );

        self::assertSame('A C D E', self::written(new OutlineItems($this->destinations())->of($outline, 'en')));
    }

    private function shown(string $written): string
    {
        $entries = '' === $written ? [] : array_map(static fn (string $entry): OutlineEntry => OutlineEntry::of($entry[0], ['en' => strtoupper($entry[0])], 'home', (int) $entry[1]), explode(' ', $written));

        return self::written(new OutlineItems($this->destinations())->of(MenuOutline::of(...$entries), 'en'));
    }

    /**
     * @param list<MenuItem> $items
     */
    private static function written(array $items): string
    {
        return implode(' ', array_map(static fn (MenuItem $item): string => $item->label.([] === $item->children ? '' : '('.self::written($item->children).')'), $items));
    }

    private function destinations(): Destinations
    {
        return new Destinations([new FixedDestinations(['home' => ['title' => 'Home', 'route' => 'app_home']])]);
    }
}
