<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Application;

use Closure;
use Override;
use Phil\MenuBuilderUi\Application\Destinations;
use Phil\MenuBuilderUi\Application\FixedDestinations;
use Phil\MenuBuilderUi\Application\OutlineItems;
use Phil\MenuBuilderUi\Application\StoredMenu;
use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBuilderUi\Tests\Unit\BrokenDestinations;
use Phil\MenuBuilderUi\Tests\Unit\MemoryOutlines;
use Phil\MenuBundle\Application\MenuBuilder;
use Phil\MenuBundle\Application\MenuContext;
use Phil\MenuBundle\Domain\Menu;
use Phil\MenuBundle\Domain\MenuItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;

#[CoversClass(StoredMenu::class)]
final class StoredMenuTest extends TestCase
{
    private MemoryOutlines $outlines;

    /** @var list<array{mixed, string, array<array-key, mixed>}> */
    private array $logs = [];

    #[Override]
    protected function setUp(): void
    {
        $this->outlines = new MemoryOutlines();
    }

    public function testTheDefaultIsShownUntilTheMenuIsSaved(): void
    {
        $default = Menu::of('other', [MenuItem::of('a', 'menu.a')], 'messages');

        self::assertEquals(Menu::of('main', $default->items, 'messages'), $this->menu($default)->build(new MenuContext()));
        self::assertEquals(Menu::of('main', []), $this->menu(null)->build(new MenuContext()));

        $this->outlines->put('main', null);
        self::assertEquals(Menu::of('main', $default->items, 'messages'), $this->menu($default)->build(new MenuContext()));

        $this->outlines->put('main', $this->saved());
        self::assertEquals(Menu::of('main', [MenuItem::of('e', 'Accueil')->withRoute('app_home')]), $this->menu($default)->build(new MenuContext(locale: 'fr')));
        self::assertSame([], $this->logs);
        self::assertEquals(Menu::of('main', $default->items, 'messages'), $this->menu($default)->default(new MenuContext()));
    }

    public function testADefaultMayBeABuilder(): void
    {
        $builder = $this->createMock(MenuBuilder::class);
        $context = new MenuContext(locale: 'fr');
        $builder->expects($this->once())->method('build')->with($context)->willReturn(Menu::of('other', [MenuItem::of('a', 'A')]));

        self::assertEquals(Menu::of('main', [MenuItem::of('a', 'A')]), $this->menu($builder)->build($context));
    }

    public function testAnUnreadableRowShowsTheDefaultAndIsLogged(): void
    {
        $this->outlines->put('main', '{"version":9}');

        self::assertEquals(Menu::of('main', [MenuItem::of('a', 'A')]), $this->menu(Menu::of('other', [MenuItem::of('a', 'A')]))->build(new MenuContext()));
        self::assertCount(1, $this->logs);
        self::assertSame(['error', 'The stored outline of the menu "{menu}" is unreadable: its default is shown.', 'main'], [$this->logs[0][0], $this->logs[0][1], $this->logs[0][2]['menu']]);
        self::assertInstanceOf(InvalidOutline::class, $this->logs[0][2]['exception']);
    }

    public function testAProviderThatFailsShowsTheDefaultAndIsLogged(): void
    {
        $this->outlines->put('main', $this->saved());

        self::assertEquals(Menu::of('main', [MenuItem::of('a', 'A')]), $this->menu(Menu::of('other', [MenuItem::of('a', 'A')]), new Destinations([new BrokenDestinations()]))->build(new MenuContext()));
        self::assertCount(1, $this->logs);
        self::assertSame(['error', 'The destinations of the menu "{menu}" failed: its default is shown.', 'main'], [$this->logs[0][0], $this->logs[0][1], $this->logs[0][2]['menu']]);
        self::assertInstanceOf(InvalidOutline::class, $this->logs[0][2]['exception']);
    }

    public function testNoLoggerIsNeeded(): void
    {
        $this->outlines->put('main', '{');
        $menu = new StoredMenu('main', 'Main', $this->outlines, new OutlineItems(new Destinations([new BrokenDestinations()])));
        self::assertSame([], $menu->build(new MenuContext())->items);

        $this->outlines->put('main', $this->saved());
        self::assertSame([], $menu->build(new MenuContext())->items);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function refused(): iterable
    {
        $name = 'The name of an edited menu is up to 100 letters, digits, "_", "-" and ".".';
        yield 'no name' => ['', 1, $name];
        yield 'a long name' => [str_repeat('a', 101), 1, $name];
        yield 'a line end' => ["main\n", 1, $name];
        yield 'before' => [' main', 1, $name];
        yield 'no level' => ['main', 0, 'The menu "main" has from 1 to 5 levels.'];
        yield 'six levels' => ['main', 6, 'The menu "main" has from 1 to 5 levels.'];
    }

    #[DataProvider('refused')]
    public function testANameAndLevelsAreThoseOfAMenu(string $name, int $levels, string $message): void
    {
        $this->expectExceptionObject(InvalidOutline::because($message));
        new StoredMenu($name, 'Main', $this->outlines, new OutlineItems(new Destinations()), $levels);
    }

    public function testTheLimitsAreAccepted(): void
    {
        $name = str_repeat('a', 100);

        self::assertSame($name, new StoredMenu($name, 'Main', $this->outlines, new OutlineItems(new Destinations()), 5)->name());
        self::assertSame(1, new StoredMenu('a', 'Main', $this->outlines, new OutlineItems(new Destinations()), 1)->maxLevels);
        self::assertSame(2, new StoredMenu('a', 'Main', $this->outlines, new OutlineItems(new Destinations()))->maxLevels);
    }

    private function saved(): string
    {
        return MenuOutline::of(OutlineEntry::of('e', ['en' => 'Home', 'fr' => 'Accueil'], 'home'))->toJson();
    }

    private function menu(Menu|MenuBuilder|null $default, ?Destinations $destinations = null): StoredMenu
    {
        $destinations ??= new Destinations([new FixedDestinations(['home' => ['title' => 'Home', 'route' => 'app_home']])]);

        return new StoredMenu('main', 'Main', $this->outlines, new OutlineItems($destinations), 2, $default, $this->logger());
    }

    private function logger(): LoggerInterface
    {
        $write = function (mixed $level, string $message, array $context): void {
            $this->logs[] = [$level, $message, $context];
        };

        return new class($write) extends AbstractLogger {
            /**
             * @param Closure(mixed, string, array<array-key, mixed>): void $write
             */
            public function __construct(
                private readonly Closure $write,
            ) {
            }

            #[Override]
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                ($this->write)($level, (string) $message, $context);
            }
        };
    }
}
