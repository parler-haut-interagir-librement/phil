<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Application;

use Override;
use Phil\MenuBuilderUi\Application\Destinations;
use Phil\MenuBuilderUi\Application\Event\MenuReset;
use Phil\MenuBuilderUi\Application\Event\MenuSaved;
use Phil\MenuBuilderUi\Application\FixedDestinations;
use Phil\MenuBuilderUi\Application\MenuDraft;
use Phil\MenuBuilderUi\Application\MenuEditor;
use Phil\MenuBuilderUi\Application\OutlineItems;
use Phil\MenuBuilderUi\Application\StartingOutline;
use Phil\MenuBuilderUi\Application\StoredMenu;
use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\Exception\MenuConflict;
use Phil\MenuBuilderUi\Domain\Exception\MenuRefused;
use Phil\MenuBuilderUi\Domain\Model\StoredOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\EntryProblem;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBuilderUi\Tests\Unit\MemoryOutlines;
use Phil\MenuBundle\Domain\Menu;
use Phil\MenuBundle\Domain\MenuItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

#[CoversClass(MenuEditor::class)]
#[CoversClass(MenuDraft::class)]
#[CoversClass(MenuSaved::class)]
#[CoversClass(MenuReset::class)]
#[CoversClass(MenuConflict::class)]
#[CoversClass(MenuRefused::class)]
#[CoversClass(EntryProblem::class)]
#[CoversClass(StoredOutline::class)]
final class MenuEditorTest extends TestCase
{
    private MemoryOutlines $outlines;

    private StoredMenu $menu;

    /** @var list<object> */
    private array $events = [];

    #[Override]
    protected function setUp(): void
    {
        $this->outlines = new MemoryOutlines();
        $this->menu = $this->storedMenu('main');
    }

    public function testMenusAreFoundByName(): void
    {
        $footer = $this->storedMenu('12');
        $editor = $this->editor(menus: [$this->menu, $footer]);

        self::assertSame([$this->menu, $footer], $editor->menus());
        self::assertSame($footer, $editor->menu('12'));
        self::assertNull($editor->menu('other'));
    }

    public function testAMenuNeverSavedOpensOnItsDefault(): void
    {
        $draft = $this->editor()->open($this->menu);

        self::assertSame(['Default'], array_column(array_column($draft->outline->entries, 'labels'), 'en'));
        self::assertSame([$this->menu, 0, false, false], [$draft->menu, $draft->revision, $draft->isStored, $draft->isUnreadable]);
    }

    public function testASavedMenuOpensAtItsRevisionWithTheLevelsOfTheMenu(): void
    {
        $outline = MenuOutline::of($this->entry('a'), $this->entry('b')->atDepth(1), $this->entry('c')->atDepth(2));
        $this->outlines->put('main', $outline->toJson(), 7);
        $draft = $this->editor()->open($this->menu);

        self::assertSame([0, 1, 1], array_column($draft->outline->entries, 'depth'));
        self::assertSame([7, true, false], [$draft->revision, $draft->isStored, $draft->isUnreadable]);
    }

    public function testAMenuPutBackOrUnreadableOpensOnItsDefaultAtItsRevision(): void
    {
        $this->outlines->put('main', null, 3);
        $draft = $this->editor()->open($this->menu);
        self::assertSame([1, 3, false, false], [\count($draft->outline->entries), $draft->revision, $draft->isStored, $draft->isUnreadable]);

        $this->outlines->put('main', '{', 4);
        $draft = $this->editor()->open($this->menu);
        self::assertSame([1, 4, false, true], [\count($draft->outline->entries), $draft->revision, $draft->isStored, $draft->isUnreadable]);
    }

    public function testASaveIsWrittenThenTold(): void
    {
        $outline = MenuOutline::of($this->entry('a'));

        self::assertSame(1, $this->editor()->save($this->menu, $outline, 0));
        self::assertEquals([new MenuSaved('main', 1, $outline)], $this->events);
        self::assertEquals($outline, $this->outlines->find('main')?->outline());
        self::assertSame('main', $this->outlines->find('main')?->menu());
        self::assertSame('2026-12-25T17:00:00+00:00', $this->outlines->find('main')->updatedAt()->format('c'));
    }

    public function testAPutBackIsWrittenThenTold(): void
    {
        $this->outlines->put('main', MenuOutline::of()->toJson(), 2);

        self::assertSame(3, $this->editor()->reset($this->menu, 2));
        self::assertEquals([new MenuReset('main', 3)], $this->events);
        self::assertNotNull($this->outlines->find('main'));
        self::assertNull($this->outlines->find('main')->outline());
    }

    public function testNoDispatcherIsNeeded(): void
    {
        $editor = new MenuEditor([$this->menu], $this->outlines, $this->destinations(), new StartingOutline($this->destinations()), new MockClock());

        self::assertSame(1, $editor->save($this->menu, MenuOutline::of($this->entry('a')), 0));
        self::assertSame(2, $editor->reset($this->menu, 1));
        self::assertSame('Home', $editor->newEntry('home')->labels['en']);
    }

    public function testASaveOverSomeoneElsesIsRefused(): void
    {
        $this->outlines->put('main', null, 2);

        foreach ([fn (): int => $this->editor()->save($this->menu, MenuOutline::of(), 1), fn (): int => $this->editor()->reset($this->menu, 1)] as $write) {
            try {
                $write();
                self::fail('It is refused.');
            } catch (MenuConflict $conflict) {
                self::assertSame('The menu "main" was saved by someone else in the meantime.', $conflict->getMessage());
                self::assertSame(['error.conflict', []], [$conflict->translationKey(), $conflict->translationParameters()]);
            }
        }

        self::assertSame([], $this->events);
    }

    public function testEntriesToCorrectAreAllNamed(): void
    {
        $outline = MenuOutline::of(OutlineEntry::of('a', ['fr' => 'A'], 'gone'), $this->entry('b'), OutlineEntry::of('c'));

        try {
            $this->editor()->save($this->menu, $outline, 0);
            self::fail('It is refused.');
        } catch (MenuRefused $menuRefused) {
            self::assertEquals([
                new EntryProblem('a', 'label', 'problem.label'),
                new EntryProblem('a', 'destination', 'problem.destination'),
                new EntryProblem('c', 'label', 'problem.label'),
            ], $menuRefused->problems);
            self::assertSame('The menu "main" cannot be saved: a: problem.label, a: problem.destination, c: problem.label.', $menuRefused->getMessage());
            self::assertSame(['error.entries', []], [$menuRefused->translationKey(), $menuRefused->translationParameters()]);
        }

        self::assertSame([[], []], [$this->outlines->rows, $this->events]);
    }

    public function testMoreLevelsThanTheMenuAreRefused(): void
    {
        $two = MenuOutline::of($this->entry('a'), $this->entry('b')->atDepth(1));
        self::assertSame(1, $this->editor()->save($this->menu, $two, 0));

        try {
            $this->editor()->save($this->menu, MenuOutline::of(...$two->entries, ...[$this->entry('c')->atDepth(2)]), 1);
            self::fail('It is refused.');
        } catch (InvalidOutline $invalidOutline) {
            self::assertSame('The menu "main" has up to 2 levels.', $invalidOutline->getMessage());
            self::assertSame(['error.too_deep', ['%limit%' => '2']], [$invalidOutline->translationKey(), $invalidOutline->translationParameters()]);
        }

        self::assertCount(1, $this->events);
    }

    public function testANewEntryIsNamedAfterItsDestinationInEachLanguage(): void
    {
        $entry = $this->editor()->newEntry('home');
        self::assertSame([['en' => 'Home', 'fr' => 'Accueil'], 'home', 0], [$entry->labels, $entry->destination, $entry->depth]);
        self::assertSame(['en' => 'Start', 'fr' => 'Accueil'], $this->editor()->newEntry('home', 'Start')->labels);

        $title = $this->editor()->newEntry(null, 'Group');
        self::assertSame([['en' => 'Group'], null], [$title->labels, $title->destination]);
        self::assertSame([[], 'gone'], [$this->editor()->newEntry('gone')->labels, $this->editor()->newEntry('gone')->destination]);
        self::assertNotSame($entry->key, $title->key);
    }

    public function testTheFirstLanguageIsTheRequiredOne(): void
    {
        $editor = $this->editor(['fr', 'en']);
        $outline = MenuOutline::of(OutlineEntry::of('a', ['en' => 'A']), OutlineEntry::of('b', ['fr' => 'B']));

        self::assertEquals([new EntryProblem('a', 'label', 'problem.label')], $editor->problems($outline));
        self::assertSame(['fr' => 'Titre'], $editor->newEntry(null, 'Titre')->labels);
    }

    public function testEnglishStandsForNoLanguage(): void
    {
        $editor = $this->editor([]);

        self::assertSame(['en' => 'A'], $editor->newEntry(null, 'A')->labels);
        self::assertSame([], $editor->problems(MenuOutline::of($this->entry('a'))));
    }

    private function entry(string $key): OutlineEntry
    {
        return OutlineEntry::of($key, ['en' => strtoupper($key)], 'home');
    }

    private function storedMenu(string $name): StoredMenu
    {
        return new StoredMenu($name, 'Main', $this->outlines, new OutlineItems($this->destinations()), 2, Menu::of('default', [MenuItem::of('d', 'Default')]));
    }

    private function destinations(): Destinations
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['home' => 'Home'], 'en');
        $translator->addResource('array', ['home' => 'Accueil'], 'fr');

        return new Destinations([new FixedDestinations(['home' => ['title' => 'home', 'route' => 'app_home']], $translator, 'messages')]);
    }

    /**
     * @param list<string>          $locales
     * @param list<StoredMenu>|null $menus
     */
    private function editor(array $locales = ['en', 'fr'], ?array $menus = null): MenuEditor
    {
        $dispatcher = self::createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(function (object $event): object {
            $this->events[] = $event;

            return $event;
        });

        return new MenuEditor($menus ?? [$this->menu], $this->outlines, $this->destinations(), new StartingOutline($this->destinations(), $locales), new MockClock('2026-12-25 17:00:00 UTC'), $dispatcher, $locales);
    }
}
