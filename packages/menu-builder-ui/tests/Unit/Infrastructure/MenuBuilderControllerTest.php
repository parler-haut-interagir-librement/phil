<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Infrastructure;

use Closure;
use Phil\MenuBuilderUi\Application\Contract\MenuAccess;
use Phil\MenuBuilderUi\Application\StoredMenu;
use Phil\MenuBuilderUi\Domain\Enum\Move;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBuilderUi\Infrastructure\Http\EditorStatus;
use Phil\MenuBuilderUi\Infrastructure\Http\MenuBuilderController;
use Phil\MenuBuilderUi\Infrastructure\Http\OutlineForm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(MenuBuilderController::class)]
#[CoversClass(OutlineForm::class)]
#[CoversClass(EditorStatus::class)]
final class MenuBuilderControllerTest extends TestCase
{
    public function testTheListNamesTheMenusThePersonEdits(): void
    {
        $response = $this->pages()->index();

        self::assertSame(['/main' => 'Main <menu>', '/footer' => 'Footer'], $this->links($response));
        self::assertSame(['/footer' => 'Footer'], $this->links($this->pages('footer')->index()));
        self::assertSame(['no-store, private', 'same-origin'], [$response->headers->get('Cache-Control'), $response->headers->get('Referrer-Policy')]);
    }

    public function testAnEmptyListIsNotARefusal(): void
    {
        $response = new EditorPages($this->access(), menus: [])->index();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('No menu', EditorPages::crawl($response)->filter('p')->text());
    }

    public function testWhoEditsNoMenuIsRefusedTheList(): void
    {
        $this->expectExceptionObject(new AccessDeniedException('This user edits no menu.'));
        $this->pages('none')->index();
    }

    /**
     * @return iterable<string, array{Closure(EditorPages): Response}>
     */
    public static function pagesOfAMenu(): iterable
    {
        yield 'open' => [static fn (EditorPages $pages): Response => $pages->open()];
        yield 'save' => [static fn (EditorPages $pages): Response => $pages->post('save')];
        yield 'reset' => [static fn (EditorPages $pages): Response => $pages->reset()];
    }

    /**
     * @param Closure(EditorPages): Response $act
     */
    #[DataProvider('pagesOfAMenu')]
    public function testEveryPageOfAMenuAsksForIt(Closure $act): void
    {
        $this->expectExceptionObject(new AccessDeniedException('This user may not edit the menu.'));
        $act($this->pages('footer'));
    }

    public function testAnUnknownMenuIsNotFound(): void
    {
        $this->expectExceptionObject(new NotFoundHttpException('There is no such menu to edit.'));
        $this->pages()->open('other');
    }

    public function testAFormFromElsewhereIsRefused(): void
    {
        $pages = $this->pages();

        foreach ([static fn (): Response => $pages->post('save', ['_token' => '']), static fn (): Response => $pages->post('up:a', ['_token' => 'false']), static fn (): Response => $pages->reset(['_token' => 'false'])] as $act) {
            try {
                $act();
                self::fail('It is refused.');
            } catch (AccessDeniedHttpException $refused) {
                self::assertSame('The form was not posted from this site, or its session ended.', $refused->getMessage());
            }
        }

        self::assertSame([], $pages->outlines->rows);
    }

    public function testAMenuNeverSavedShowsItsDefault(): void
    {
        $response = $this->pages()->open();
        $page = EditorPages::crawl($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['no-store, private', 'same-origin'], [$response->headers->get('Cache-Control'), $response->headers->get('Referrer-Policy')]);
        self::assertMatchesRegularExpression('/^e\w{15}0:home e\w{15}0$/', EditorPages::written($response));
        self::assertStringStartsWith('This menu was never saved here', $page->filter('.phil-menu-notice')->text());
        self::assertSame('Edit the menu “Main <menu>”', $page->filter('h1')->text());
        self::assertSame('0', $page->filter('input[name="revision"]')->attr('value'));
        self::assertSame('', EditorPages::status($response));
        self::assertCount(0, $page->filter('details, [role="alert"]'));
        self::assertSame('false', $page->filter('[data-controller]')->attr('data-phil--menu-builder-ui--editor-changed-value'));
        self::assertSame(['Label (English)', 'Label (French)'], \array_slice($page->filter('.phil-menu-entry label')->each(static fn (Crawler $label): string => $label->text()), 0, 2));
        self::assertSame(['English', 'French'], $page->filter('h3')->each(static fn (Crawler $title): string => $title->text()));
    }

    public function testAnUnreadableMenuSaysSo(): void
    {
        $pages = $this->pages();
        $pages->outlines->put('main', '{', 4);

        $page = EditorPages::crawl($pages->open());

        self::assertStringStartsWith('What was saved for this menu cannot be read.', $page->filter('.phil-menu-notice')->text());
        self::assertSame('4', $page->filter('input[name="revision"]')->attr('value'));
        self::assertCount(1, $page->filter('details form input[name="revision"][value="4"]'));
    }

    public function testAMissingLabelIsNotBlamedBeforeTheMenuIsTouchedButAGonePageIs(): void
    {
        $pages = $this->pages();
        $pages->outlines->put('main', MenuOutline::of(OutlineEntry::of('a', ['fr' => 'A'], 'gone'), OutlineEntry::of('b', ['fr' => 'B']))->toJson());

        $page = EditorPages::crawl($pages->open());
        self::assertSame(['#phil-menu-a-destination'], $page->filter('[role="alert"] a')->each(static fn (Crawler $link): ?string => $link->attr('href')));
        self::assertSame('gone', $page->filter('#phil-menu-a-destination option[selected]')->attr('value'));
        self::assertSame('A page that no longer exists', $page->filter('#phil-menu-a-destination option[selected]')->text());
        self::assertCount(0, $page->filter('[data-controller] > .phil-menu-notice'));

        $page = EditorPages::crawl($pages->post('preview', ['entries' => ['a' => ['label' => ['fr' => 'A']]]]));
        self::assertSame(['#phil-menu-a-label'], $page->filter('[role="alert"] a')->each(static fn (Crawler $link): ?string => $link->attr('href')));
        self::assertCount(1, $page->filter('#phil-menu-a-label[aria-invalid="true"]'));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function buttons(): iterable
    {
        yield 'up' => ['up:c', 'c0 a0 b1', '“C” moved: 1 of 2, level 1.', 'up:c'];
        yield 'down' => ['down:a', 'c0 a0 b1', '“A” moved: 2 of 2, level 1.', 'down:a'];
        yield 'in' => ['in:c', 'a0 b1 c1', '“C” moved: 2 of 2 under “A”, level 2.', 'in:c'];
        yield 'out' => ['out:b', 'a0 b0 c0', '“B” moved: 2 of 3, level 1.', 'out:b'];
        yield 'stuck up' => ['up:a', 'a0 b1 c0', '“A” is already the first at its level.', 'up:a'];
        yield 'stuck down' => ['down:c', 'a0 b1 c0', '“C” is already the last at its level.', 'down:c'];
        yield 'stuck in' => ['in:b', 'a0 b1 c0', '“B” cannot go one level down here.', 'in:b'];
        yield 'stuck out' => ['out:c', 'a0 b1 c0', '“C” is already at the first level.', 'out:c'];
        yield 'unknown' => ['up:z', 'a0 b1 c0', '', ''];
        yield 'removal of an unknown one' => ['remove:z', 'a0 b1 c0', '', ''];
        yield 'more than a key' => ['up:c:x', 'a0 b1 c0', '', ''];
    }

    #[DataProvider('buttons')]
    public function testAButtonMovesAnEntryAndKeepsTheFocus(string $action, string $written, string $status, string $focus): void
    {
        $pages = $this->pages();
        $response = $pages->post($action, ['entries' => EditorPages::entries('a0 b1 c0')]);
        $page = EditorPages::crawl($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($written, EditorPages::written($response));
        self::assertSame($status, EditorPages::status($response));
        self::assertSame('' === $focus ? [] : [$focus], $page->filter('[autofocus]')->each(static fn (Crawler $button): ?string => $button->attr('value')));
        self::assertSame('true', $page->filter('[data-controller]')->attr('data-phil--menu-builder-ui--editor-changed-value'));
        self::assertSame(['These changes are not saved yet.'], $page->filter('form ~ .phil-menu-notice, [data-controller] > .phil-menu-notice')->each(static fn (Crawler $notice): string => $notice->text()));
        self::assertSame([], $pages->outlines->rows);
    }

    public function testAButtonThatCanDoNothingSaysSo(): void
    {
        $page = EditorPages::crawl($this->pages()->post('preview', ['entries' => EditorPages::entries('a0 b1 c0')]));

        self::assertSame(
            ['up:a', 'in:a', 'out:a', 'up:b', 'down:b', 'in:b', 'down:c', 'out:c'],
            $page->filter('.phil-menu-entry button[aria-disabled="true"]')->each(static fn (Crawler $button): ?string => $button->attr('value')),
        );
    }

    public function testTheEntriesAreNamedInTheLanguageOfThePage(): void
    {
        $response = $this->pages()->post('in:c', ['entries' => EditorPages::entries('a0 b1 c0')], locale: 'fr');

        self::assertSame('« C fr » déplacé : 2 sur 2 sous « A fr », niveau 2.', str_replace("\u{00A0}", ' ', EditorPages::status($response)));
        self::assertStringContainsString('fr', EditorPages::status($this->pages()->post('remove:c', ['entries' => EditorPages::entries('a0 c0')], locale: 'fr')));
        self::assertStringContainsString('Page d’accueil', EditorPages::status($this->pages()->post('add', ['new_label' => 'Page d’accueil'], locale: 'fr')));
    }

    public function testAnEntryIsRemovedWhatWasUnderItStays(): void
    {
        $response = $this->pages()->post('remove:a', ['entries' => EditorPages::entries('a0 b1 c0')]);

        self::assertSame('b0 c0', EditorPages::written($response));
        self::assertSame('“A” was removed. What was under it went up one level.', EditorPages::status($response));
        self::assertCount(1, EditorPages::crawl($response)->filter('ol[autofocus]'));
    }

    public function testAnEntryIsAddedAndTheFieldsAreEmptied(): void
    {
        $response = $this->pages()->post('add', ['new_destination' => 'help', 'new_label' => ' Our  help ', 'entries' => EditorPages::entries('a0')]);
        $page = EditorPages::crawl($response);

        self::assertMatchesRegularExpression('/^a0 e\w{15}0:help$/', EditorPages::written($response));
        self::assertSame('“Our help” was added at the end of the menu.', EditorPages::status($response));
        self::assertSame(['Our help'], $page->filter('input[autofocus]')->each(static fn (Crawler $field): ?string => $field->attr('value')));
        self::assertSame('', $page->filter('#phil-menu-new-label')->attr('value'));
        self::assertCount(0, $page->filter('#phil-menu-new-destination option[selected]'));
    }

    public function testADestinationAloneOrALabelAloneIsEnoughToAdd(): void
    {
        self::assertSame('“Help” was added at the end of the menu.', EditorPages::status($this->pages()->post('add', ['new_destination' => 'help'])));
        self::assertSame('“Group” was added at the end of the menu.', EditorPages::status($this->pages()->post('add', ['new_label' => 'Group'])));

        $nothing = $this->pages()->post('add', ['new_label' => ' ', 'new_destination' => 'javascript:alert(1)']);
        self::assertSame('', EditorPages::written($nothing));
        self::assertSame('Choose a page or write a label to add an entry.', EditorPages::status($nothing));
        self::assertCount(1, EditorPages::crawl($nothing)->filter('#phil-menu-add-title[autofocus]'));
    }

    public function testOneEntryTooManyIsRefusedAndTheMenuStays(): void
    {
        $entries = [];

        for ($number = 1; $number <= 200; ++$number) {
            $entries['k'.$number] = ['depth' => '0', 'label' => ['en' => 'A'], 'destination' => ''];
        }

        $response = $this->pages()->post('add', ['new_label' => 'More', 'entries' => $entries]);
        self::assertSame(422, $response->getStatusCode());
        self::assertSame('A menu has up to 200 entries.', EditorPages::crawl($response)->filter('[role="alert"] p')->text());
        self::assertCount(200, EditorPages::crawl($response)->filter('.phil-menu-entry'));
        self::assertSame('More', EditorPages::crawl($response)->filter('#phil-menu-new-label')->attr('value'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function quietButtons(): iterable
    {
        yield 'search' => ['search', 'The lists of pages were updated.', '#phil-menu-add-title'];
        yield 'preview' => ['preview', 'The preview is up to date.', '#phil-menu-preview-title'];
        yield 'move' => ['up:a', '“A” is already the first at its level.', 'button[value="up:a"]'];
    }

    #[DataProvider('quietButtons')]
    public function testWhatIsAboutToBeAddedStaysUntilItIs(string $action, string $status, string $focus): void
    {
        $response = $this->pages()->post($action, ['new_label' => 'Later', 'new_destination' => 'home', 'entries' => EditorPages::entries('a0')]);
        $page = EditorPages::crawl($response);

        self::assertSame($status, EditorPages::status($response));
        self::assertCount(1, $page->filter($focus.'[autofocus]'));
        self::assertCount(1, $page->filter('[autofocus]'));
        self::assertSame('Later', $page->filter('#phil-menu-new-label')->attr('value'));
        self::assertSame('home', $page->filter('#phil-menu-new-destination option[selected]')->attr('value'));
    }

    public function testASearchNarrowsTheListsAndKeepsTheChosenPages(): void
    {
        $page = EditorPages::crawl($this->pages()->post('search', ['search' => ' HELP ', 'entries' => EditorPages::entries('a0:home')]));

        self::assertSame(['', 'help'], $this->options($page, '#phil-menu-new-destination'));
        self::assertSame(['', 'home', 'help'], $this->options($page, '#phil-menu-a-destination'));
        self::assertSame('Home page', $page->filter('#phil-menu-a-destination option[selected]')->text());
        self::assertSame('HELP', $page->filter('#phil-menu-search')->attr('value'));

        $none = EditorPages::crawl($this->pages()->post('search', ['search' => str_repeat('z', 101)]));
        self::assertStringEndsWith('No page was found.', $none->filter('#phil-menu-search-help')->text());
        self::assertSame(str_repeat('z', 100), $none->filter('#phil-menu-search')->attr('value'));
    }

    public function testOnlySoManyDestinationsAreListed(): void
    {
        $page = EditorPages::crawl(new EditorPages($this->access(), choices: 2)->open('footer'));

        self::assertSame(['', 'home', 'help'], $this->options($page, '#phil-menu-new-destination'));
        self::assertStringEndsWith('The first 2 are listed: search to find the others.', $page->filter('#phil-menu-search-help')->text());
        self::assertStringEndsWith('whose title holds these words.', EditorPages::crawl($this->pages()->open('footer'))->filter('#phil-menu-search-help')->text());
    }

    public function testDestinationsThatLookAlikeAreNotConfused(): void
    {
        $page = EditorPages::crawl($this->pages()->post('preview', ['entries' => EditorPages::entries('a0:1 b0:01')]));

        self::assertSame(['1'], $page->filter('#phil-menu-a-destination option[selected]')->each(static fn (Crawler $option): ?string => $option->attr('value')));
        self::assertSame(['01'], $page->filter('#phil-menu-b-destination option[selected]')->each(static fn (Crawler $option): ?string => $option->attr('value')));
    }

    public function testASavedMenuIsShownAgain(): void
    {
        $pages = $this->pages();
        $response = $pages->post('save', ['entries' => EditorPages::entries('a0:home b1:help c0:social')]);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame([303, '/main?done=saved'], [$response->getStatusCode(), $response->getTargetUrl()]);
        self::assertSame(1, $pages->outlines->find('main')?->revision());

        $shown = $pages->open(query: ['done' => 'saved']);
        self::assertSame('a0:home b1:help c0:social', EditorPages::written($shown));
        self::assertSame('The menu is saved. The public sees it now.', EditorPages::status($shown));
        self::assertCount(0, EditorPages::crawl($shown)->filter('[data-controller] > .phil-menu-notice'));
        self::assertSame('', EditorPages::status($pages->open(query: ['done' => 'hacked'])));
        self::assertSame(['AB', 'C'], \array_slice(EditorPages::crawl($shown)->filter('div[lang="en"] > ul > li')->each(static fn (Crawler $item): string => str_replace(' ', '', $item->text())), 0, 2));
    }

    public function testAConflictKeepsTheWorkAndTheRevision(): void
    {
        $pages = $this->pages();
        $pages->outlines->put('main', null, 5);

        foreach ([1, 2] as $try) {
            $response = $pages->post('save', ['revision' => '4', 'entries' => EditorPages::entries('a0:home')]);
            self::assertSame(409, $response->getStatusCode(), (string) $try);
            self::assertSame('a0:home', EditorPages::written($response));
            self::assertSame('4', EditorPages::crawl($response)->filter('input[name="revision"]')->attr('value'));
            self::assertStringStartsWith('Someone else saved this menu', EditorPages::crawl($response)->filter('[role="alert"]')->text());
        }
    }

    public function testAForgedRevisionIsAConflict(): void
    {
        $pages = $this->pages();
        $pages->outlines->put('main', null, 5);

        foreach (['2147483647', '9223372036854775807'] as $revision) {
            $response = $pages->post('save', ['revision' => $revision]);
            self::assertSame(409, $response->getStatusCode());
            self::assertSame('2147483646', EditorPages::crawl($response)->filter('input[name="revision"]')->attr('value'));
            self::assertSame(409, $pages->reset(['revision' => $revision])->getStatusCode());
        }

        self::assertSame('0', EditorPages::crawl($pages->post('preview', ['revision' => '-3']))->filter('input[name="revision"]')->attr('value'));
    }

    public function testAnEntryToCorrectIsRefused(): void
    {
        $pages = $this->pages();
        $response = $pages->post('save', ['entries' => EditorPages::entries('a0:unknown')]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('Some entries need a correction before the menu is saved.', EditorPages::crawl($response)->filter('[role="alert"] p')->text());
        self::assertSame([], $pages->outlines->rows);
    }

    public function testAFormCutShortSavesNothing(): void
    {
        $pages = $this->pages();
        $response = $pages->post('save', ['complete' => '', 'entries' => EditorPages::entries('a0')]);

        self::assertSame(422, $response->getStatusCode());
        self::assertStringStartsWith('The server received only part of the menu.', EditorPages::crawl($response)->filter('[role="alert"]')->text());
        self::assertStringStartsWith('This menu was never saved here', EditorPages::crawl($response)->filter('.phil-menu-notice')->text());
        self::assertSame([], $pages->outlines->rows);
        self::assertSame('', EditorPages::status($pages->post('save', ['complete' => '', 'done' => 'saved'])));
    }

    public function testFieldsOfAnotherShapeAreEmpty(): void
    {
        $long = str_repeat('é', 201);
        $response = $this->pages()->post('preview', ['entries' => [
            12 => 'text',
            'a' => ['depth' => ['1'], 'label' => 'text', 'destination' => ['home']],
            'b' => ['depth' => '9', 'label' => ['en' => ['A'], 'fr' => $long, 'de' => 'A'], 'destination' => '//evil.example'],
            'c' => ['depth' => '-1', 'label' => ['en' => '<b>C</b>']],
        ]]);
        $page = EditorPages::crawl($response);

        self::assertSame('120 a0 b1 c0', EditorPages::written($response));
        self::assertSame('', $page->filter('#phil-menu-b-label')->attr('value'));
        self::assertSame(str_repeat('é', 200), $page->filter('#phil-menu-b-label-fr')->attr('value'));
        self::assertCount(0, $page->filter('b'));
        self::assertSame('<b>C</b>', $page->filter('#phil-menu-c-name')->text());
    }

    public function testAFormHoldsUpToFiveLevels(): void
    {
        $request = Request::create('/', 'POST', ['complete' => '1', 'entries' => EditorPages::entries('a0 b1 c2 d3 e4')]);

        self::assertSame([0, 1, 2, 3, 4], array_column(OutlineForm::submitted($request, 5, ['en'])->outline->entries, 'depth'));
    }

    public function testThePlaceIsGivenAsTexts(): void
    {
        $before = MenuOutline::of(OutlineEntry::of('a', ['en' => 'A']), OutlineEntry::of('b', ['en' => 'B']));

        self::assertSame(['%label%' => 'B', '%position%' => '1', '%count%' => '2', '%level%' => '1'], EditorStatus::moved($before, $before->move('b', Move::Up, 2), 'b', 'up', 'en', ['en'])?->parameters);
    }

    public function testAnEntryWithoutAKeyIsRefused(): void
    {
        $response = $this->pages()->post('save', ['entries' => [str_repeat('a', 101) => []]]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('The menu that was sent is not valid. Nothing was saved.', EditorPages::crawl($response)->filter('[role="alert"] p')->text());
    }

    public function testATextInPlaceOfTheEntriesIsABadRequest(): void
    {
        $this->expectException(BadRequestException::class);
        $this->pages()->post('save', ['entries' => 'a']);
    }

    public function testAMenuOfOneLevelHasNoButtonForLevels(): void
    {
        $response = $this->pages()->post('preview', ['entries' => EditorPages::entries('a0 b1')], 'footer');

        self::assertSame('a0 b0', EditorPages::written($response));
        self::assertSame(['up:a', 'down:a', 'remove:a'], EditorPages::crawl($response)->filter('[data-key="a"] button[name]')->each(static fn (Crawler $button): ?string => $button->attr('value')));
    }

    public function testAMenuPutBackIsShownWithItsDefault(): void
    {
        $pages = $this->pages();
        $pages->outlines->put('main', MenuOutline::of()->toJson(), 2);

        $response = $pages->reset(['revision' => '2']);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame([303, '/main?done=reset'], [$response->getStatusCode(), $response->getTargetUrl()]);
        self::assertSame('The default menu is back.', EditorPages::status($pages->open(query: ['done' => 'reset'])));

        $conflict = $pages->reset(['revision' => '2']);
        self::assertSame(409, $conflict->getStatusCode());
        self::assertSame('3', EditorPages::crawl($conflict)->filter('input[name="revision"]')->attr('value'));
        self::assertSame('Someone else saved this menu since you opened it. Nothing was changed, and the page now shows their version.', EditorPages::crawl($conflict)->filter('[role="alert"]')->text());
    }

    public function testTheEntriesToCorrectAreNamedAsInTheRestOfThePage(): void
    {
        $page = EditorPages::crawl($this->pages()->post('save', ['entries' => EditorPages::entries('a0:unknown')], locale: 'fr'));

        self::assertSame([$page->filter('#phil-menu-a-name')->text()], $page->filter('[role="alert"] a')->each(static fn (Crawler $link): string => $link->text()));
    }

    public function testAMenuNearTheLimitOfTheServerIsSaid(): void
    {
        if ('1000' !== \ini_get('max_input_vars')) {
            self::markTestSkipped('This test needs max_input_vars at its default, 1000.');
        }

        // Two fields and a label for each language, for each entry and one more, and ten other fields.
        self::assertFalse(OutlineForm::isTooLong($this->outline(197), 3));
        self::assertTrue(OutlineForm::isTooLong($this->outline(198), 3));
        self::assertFalse(OutlineForm::isTooLong($this->outline(98), 8));
        self::assertTrue(OutlineForm::isTooLong($this->outline(99), 8));

        $entries = array_fill_keys(array_map(static fn (int $number): string => 'k'.$number, range(1, 98)), []);
        $locales = ['en', 'fr', 'de', 'es', 'it', 'pt', 'nl', 'da'];
        self::assertStringNotContainsString('nears the number of fields', (string) new EditorPages($this->access(), $locales)->post('preview', ['entries' => $entries])->getContent());
        self::assertStringContainsString('nears the number of fields', (string) new EditorPages($this->access(), $locales)->post('preview', ['entries' => [...$entries, 'more' => []]])->getContent());
    }

    /**
     * @return array<string, string>
     */
    private function links(Response $response): array
    {
        $links = [];
        EditorPages::crawl($response)->filter('li a')->each(static function (Crawler $link) use (&$links): void {
            $links[(string) $link->attr('href')] = $link->text();
        });

        return $links;
    }

    /**
     * @return list<string|null>
     */
    private function options(Crawler $page, string $select): array
    {
        return $page->filter($select.' option')->each(static fn (Crawler $option): ?string => $option->attr('value'));
    }

    private function outline(int $entries): MenuOutline
    {
        return MenuOutline::of(...array_map(static fn (int $number): OutlineEntry => OutlineEntry::of('e'.$number), range(1, $entries)));
    }

    private function pages(?string $only = null): EditorPages
    {
        return new EditorPages($this->access($only));
    }

    private function access(?string $only = null): MenuAccess
    {
        $access = self::createStub(MenuAccess::class);
        $access->method('canEdit')->willReturnCallback(static fn (StoredMenu $menu): bool => null === $only || $menu->name() === $only);

        return $access;
    }
}
