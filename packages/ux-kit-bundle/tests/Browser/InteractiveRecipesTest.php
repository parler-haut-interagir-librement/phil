<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Browser;

use Facebook\WebDriver\Remote\DriverCommand;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\UxKitBundle\Application\CelebrationStream;
use Phil\UxKitBundle\Test\BrowserTestCase;
use Phil\UxKitBundle\Test\RecipesPage;
use Phil\UxKitBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What the browser and the controllers do together, which nothing short of a browser can show: the top layer, the place
 * on screen, the focus, Escape and the arrows, in clear, in dark and right to left, against the stylesheet.
 */
#[CoversNothing]
final class InteractiveRecipesTest extends BrowserTestCase
{
    /**
     * Counts, in `window.drawn`, the canvases that come into the celebration, `window.canvas` being what the first looks
     * like. From inside the page: a run lasts a second and a half, less than a loaded machine may let pass between two
     * commands of the test.
     */
    private const string WATCH = 'window.drawn = 0; window.canvas = null; new MutationObserver((records) => records.forEach((record) => record.addedNodes.forEach((node) => { if ("CANVAS" !== node.nodeName) { return; } const style = getComputedStyle(node), box = node.getBoundingClientRect(); window.drawn++; window.canvas ??= [node.getAttribute("aria-hidden"), style.pointerEvents, style.position, Math.round(box.width) === document.documentElement.clientWidth && Math.round(box.height) === document.documentElement.clientHeight, !document.elementsFromPoint(innerWidth / 2, innerHeight / 2).includes(node)]; }))).observe(document.querySelector("#victory"), {childList: true});';

    /**
     * Holds the celebration as soon as its canvas comes, as when the tab is hidden: however slow the machine, the canvas
     * stays for what the test reads of it.
     */
    private const string HOLD = 'new MutationObserver((records) => { if (records.some((record) => [...record.addedNodes].some((node) => "CANVAS" === node.nodeName))) { Object.defineProperty(document, "hidden", {configurable: true, get: () => true}); document.dispatchEvent(new Event("visibilitychange")); } }).observe(document.querySelector("#victory"), {childList: true});';

    /**
     * The page in clear, then under the strict policy.
     *
     * @return iterable<string, array{string}>
     */
    public static function plainAndStrict(): iterable
    {
        yield 'clear' => ['index.html'];
        yield 'clear under a strict policy' => ['strict.html'];
    }

    #[Override]
    protected static function recipesPage(): RecipesPage
    {
        return new RecipesPage(
            new TestKernel('test', true),
            TestKernel::KIT_DIR,
            __DIR__.'/resources',
            TestKernel::KIT_DIR.'/../ux-css/dist/phil-ux.css',
            sys_get_temp_dir().'/phil-ux-kit-browser',
            __DIR__.'/node_modules/@hotwired/stimulus/dist/stimulus.js',
        );
    }

    #[Override]
    protected static function screenshots(): string
    {
        return __DIR__.'/screenshots';
    }

    /**
     * Each layout of the images, its part of the page and its reference screenshot.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function layouts(): iterable
    {
        yield 'a fixed image' => ['#layout-fixed', 'image-fixed'];
        yield 'a constrained image' => ['#layout-constrained', 'image-constrained'];
        yield 'an image across its box' => ['#layout-full-width', 'image-full-width'];
        yield 'an image cropped to a ratio' => ['#layout-ratio', 'image-ratio'];
        yield 'a gallery in a grid' => ['#layout-grid', 'gallery-grid'];
        yield 'a figure of three columns' => ['#layout-columns', 'figure-columns'];
    }

    /**
     * Each layout looks as it did when its reference was taken, within the tolerance of `Screenshots`: a change of the
     * stylesheet or of a recipe that moves, resizes or crops an image shows here before a release.
     */
    #[DataProvider('layouts')]
    public function testEachLayoutLooksAsItsReference(string $selector, string $name): void
    {
        $this->open('index.html');
        $this->assertLooksLike($selector, $name);
    }

    #[DataProvider('modes')]
    public function testADialogIsModalKeepsTheFocusAndEscapeGivesItBack(string $page): void
    {
        $this->open($page);
        $this->focus('#open-dialog');
        $this->press(WebDriverKeys::ENTER);
        $this->waitForFocus('#in-dialog');

        self::assertTrue($this->read('document.querySelector("#dialog-modal").matches(":modal")'));
        self::assertSame('hidden', $this->read('getComputedStyle(document.documentElement).overflow'));
        self::assertTrue($this->read('(() => { const b = document.querySelector("#dialog-modal").getBoundingClientRect(), c = document.querySelector("#dialog-modal .isDialogClose").getBoundingClientRect(); return c.top >= b.top && c.bottom <= b.bottom && c.left >= b.left && c.right <= b.right; })()'));

        $this->press(WebDriverKeys::ESCAPE);
        $this->waitForFocus('#open-dialog');

        self::assertFalse($this->read('document.querySelector("#dialog-modal").open'));
        $this->waitUntil('document.querySelector("#open-dialog").getAttribute("aria-expanded") === "false"');
    }

    /**
     * A click on the backdrop closes the dialog that asks for it, by `closedby="any"` or by the controller, and leaves
     * the one that does not; the trigger follows either way.
     */
    #[DataProvider('modes')]
    public function testAClickOnTheBackdropClosesOnlyWhatAsksForItAndTheCancelButtonToo(string $page): void
    {
        $this->open($page);
        $this->click('#open-dialog');
        $this->waitUntil('document.querySelector("#dialog-modal").open');
        $this->waitUntil('document.querySelector("#open-dialog").getAttribute("aria-expanded") === "true"');

        $this->clickBeside('#dialog-modal');
        self::assertTrue($this->read('document.querySelector("#dialog-modal").open'));

        $this->click('#cancel-dialog');
        $this->waitUntil('!document.querySelector("#dialog-modal").open');
        $this->waitUntil('document.querySelector("#open-dialog").getAttribute("aria-expanded") === "false"');

        $this->click('#open-light');
        $this->waitUntil('document.querySelector("#dialog-light").open');
        $this->clickBeside('#dialog-light');
        $this->waitUntil('!document.querySelector("#dialog-light").open');
        $this->waitUntil('document.querySelector("#open-light").getAttribute("aria-expanded") === "false"');
    }

    #[DataProvider('modes')]
    public function testASheetLiesAgainstItsEdge(string $page): void
    {
        $this->open($page);
        $this->focus('#open-sheet');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector("#sheet-panel").open');
        $this->waitUntil('getComputedStyle(document.querySelector("#sheet-panel")).translate === "0px" || getComputedStyle(document.querySelector("#sheet-panel")).translate === "none"');

        $expected = $this->isRightToLeft($page)
            ? 'document.querySelector("#sheet-panel").getBoundingClientRect().left === 0'
            : 'Math.round(document.querySelector("#sheet-panel").getBoundingClientRect().right) === Math.round(document.documentElement.getBoundingClientRect().right)';
        $this->waitUntil($expected);

        $this->press(WebDriverKeys::ESCAPE);
        $this->waitForFocus('#open-sheet');
    }

    #[DataProvider('modes')]
    public function testAPopoverOpensAgainstItsTriggerAndEscapeClosesIt(string $page): void
    {
        $this->open($page);
        $this->focus('[popovertarget="filters"]');
        $this->press(WebDriverKeys::ENTER);
        $this->waitForFocus('#in-popover');

        self::assertTrue($this->read('document.querySelector("#filters").matches(":popover-open")'));
        $this->assertStandsBy('#filters', '#open-popover', 'bottom', $this->isRightToLeft($page) ? 'right' : 'left');
        self::assertSame('', $this->read('document.querySelector("#filters").style.cssText'), 'the stylesheet alone places it');

        $this->press(WebDriverKeys::ESCAPE);
        $this->waitForFocus('[popovertarget="filters"]');

        self::assertFalse($this->read('document.querySelector("#filters").matches(":popover-open")'));
    }

    /**
     * The invoker and the stylesheet are enough: without its controller, the panel opens against its button.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testAPopoverStandsByItsTriggerWithoutItsController(string $page): void
    {
        $this->open($page);
        $this->perform('document.querySelector(".hasPopover").removeAttribute("data-controller")');
        $this->focus('#open-popover');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector("#filters").matches(":popover-open")');

        $this->assertStandsBy('#filters', '#open-popover', 'bottom', $this->isRightToLeft($page) ? 'right' : 'left');
    }

    #[DataProvider('modes')]
    public function testAPanelGoesToTheOtherSideIsPushedBackOrLiesAtTheFootOfTheScreen(string $page): void
    {
        $this->open($page);
        $place = 'document.querySelector(".hasPopover").style.cssText = "position: fixed; inset: %s"';
        $this->perform(\sprintf($place, 'auto auto 0 50%'));
        $this->focus('#open-popover');
        $this->press(WebDriverKeys::ENTER);
        $this->waitForFocus('#in-popover');
        $this->assertStandsBy('#filters', '#open-popover', 'top', $this->isRightToLeft($page) ? 'right' : 'left');

        $this->perform(\sprintf($place, $this->isRightToLeft($page) ? '50% auto auto 0' : '50% 0 auto auto'));
        $this->assertStandsBy('#filters', '#open-popover', 'bottom');
        self::assertTrue($this->read('(() => { const panel = document.querySelector("#filters").getBoundingClientRect(); return panel.left >= 0 && panel.right <= document.documentElement.clientWidth; })()'), 'pushed back into the screen');

        $this->perform('document.querySelector("#filters").style.blockSize = "80vh"');
        $this->waitUntil('Math.abs(document.querySelector("#filters").getBoundingClientRect().bottom - innerHeight) < 1');
    }

    /**
     * What the controllers left where it was, the tooltip and the submenu, follows the page like the others.
     */
    #[DataProvider('modes')]
    public function testATooltipAndASubmenuFollowTheirTriggerWhileThePageScrolls(string $page): void
    {
        $this->open($page);
        $this->perform('document.querySelector("#hint").scrollIntoView({block: "center"})');
        $this->perform('document.querySelector("#hint_trigger").focus({preventScroll: true})');
        $this->waitUntil('document.querySelector("#hint_wrapper").matches(":popover-open")');
        $this->perform('scrollBy(0, 60)');
        $this->assertStandsBy('#hint_wrapper', '#hint_trigger', 'top');
        $this->press(WebDriverKeys::ESCAPE);

        // At the start of the page, where the submenu has room on its side.
        $this->perform('document.querySelector("[data-slot=dropdown-menu]").style.cssText = "position: absolute; inset-inline-start: 0"');
        $this->focus('#dropdown-menu-actions-trigger');
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitForFocus('#dropdown-menu-actions-content [data-slot=dropdown-menu-item]');
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitForFocus('#more');
        $this->press($this->isRightToLeft($page) ? WebDriverKeys::ARROW_LEFT : WebDriverKeys::ARROW_RIGHT);
        $this->waitForFocus('#archive');
        $this->perform('scrollBy(0, 60)');
        $this->assertStandsBy('#more + [popover]', '#more', $this->isRightToLeft($page) ? 'left' : 'right', 'top');
    }

    /**
     * `left` and `right` are the start and the end of the reading direction, as for `Sheet`.
     */
    #[DataProvider('modes')]
    public function testATooltipAtTheEndStandsAsideAndKeepsItsOffset(string $page): void
    {
        $rtl = $this->isRightToLeft($page);
        $this->open($page);
        $this->focus('#aside_trigger');
        $this->waitUntil('document.querySelector("#aside_wrapper").matches(":popover-open")');

        $this->assertStandsBy('#aside_wrapper', '#aside_trigger', $rtl ? 'left' : 'right', room: 12);
        self::assertSame([$rtl ? 'right' : 'left'], $this->arrows('#aside_wrapper', '#aside_trigger'));
    }

    #[DataProvider('modes')]
    public function testAMenuOpensAtTheArrowAndItsSubmenuAtTheSideArrow(string $page): void
    {
        $forward = $this->isRightToLeft($page) ? WebDriverKeys::ARROW_LEFT : WebDriverKeys::ARROW_RIGHT;

        $this->open($page);
        // At the start of the page, where the submenu has room on its side.
        $this->perform('document.querySelector("[data-slot=dropdown-menu]").style.cssText = "position: absolute; inset-inline-start: 0"');
        $this->focus('#dropdown-menu-actions-trigger');
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitForFocus('#dropdown-menu-actions-content [data-slot=dropdown-menu-item]');
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitForFocus('#more');
        $this->press($forward);
        $this->waitForFocus('#archive');

        self::assertTrue($this->read('document.querySelector("#more").parentElement.querySelector("[popover]").matches(":popover-open")'));
        $this->waitUntil('document.querySelector("#more").getAttribute("aria-expanded") === "true"');
        $this->assertStandsBy('#dropdown-menu-actions-content', '#dropdown-menu-actions-trigger', 'bottom', $this->isRightToLeft($page) ? 'right' : 'left');
        $this->assertStandsBy('#more + [popover]', '#more', $this->isRightToLeft($page) ? 'left' : 'right', 'top');

        $this->press(WebDriverKeys::ESCAPE);
        $this->waitForFocus('#more');

        self::assertTrue($this->read('document.querySelector("#dropdown-menu-actions-content").matches(":popover-open")'), 'Escape closes the submenu alone');

        $this->press(WebDriverKeys::ESCAPE);
        $this->waitForFocus('#dropdown-menu-actions-trigger');
    }

    #[DataProvider('modes')]
    public function testASelectIsTheCustomizableSelectAndChoosesAtTheKeyboard(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));

        self::assertSame([], $this->axe('#select'));
        self::assertSame('base-select', $this->read('getComputedStyle(document.querySelector("#fruit")).appearance'));

        $this->focus('#fruit');
        $this->press('c');

        self::assertSame('c', $this->read('document.querySelector("#fruit").value'));
    }

    #[DataProvider('modes')]
    public function testTabsMoveAtTheArrowsAndOnlyOnePanelShows(string $page): void
    {
        $forward = $this->isRightToLeft($page) ? WebDriverKeys::ARROW_LEFT : WebDriverKeys::ARROW_RIGHT;

        $this->open($page);
        $this->focus('#tab-first');
        $this->press($forward);
        $this->waitForFocus('#tab-second');

        self::assertSame(['none', 'block', 'none'], $this->read('[...document.querySelectorAll("[data-slot=tabs-content]")].map((panel) => getComputedStyle(panel).display)'));
        self::assertSame('true', $this->read('document.querySelector("#tab-second").getAttribute("aria-selected")'));
    }

    #[DataProvider('modes')]
    public function testAnAccordionKeepsOneItemOpenWithoutAScript(string $page): void
    {
        $this->open($page);
        $this->focus('#faq-one-trigger');
        $this->press(WebDriverKeys::TAB);
        $this->waitForFocus('#faq-two-trigger');
        $this->press(WebDriverKeys::SPACE);
        $this->waitUntil('document.querySelector("[data-value=two]").open');

        self::assertSame([false, true, false], $this->read('[...document.querySelectorAll("[data-slot=accordion-item]")].map((item) => item.open)'));
        self::assertNull($this->read('document.querySelector("#faq").getAttribute("data-controller")'));
        self::assertNotSame('0px', $this->read('getComputedStyle(document.querySelector("#faq")).borderBlockStartWidth'));
        $this->waitUntil('document.querySelector("#faq-two-content").getBoundingClientRect().height > 0');
    }

    #[DataProvider('modes')]
    public function testATooltipShowsOnTheFocusAndEscapeDismissesIt(string $page): void
    {
        $this->open($page);
        $this->focus('#hint_trigger');
        $this->waitUntil('document.querySelector("#hint_wrapper").matches(":popover-open")');

        self::assertTrue($this->read('(() => { const w = document.querySelector("#hint_wrapper").getBoundingClientRect(), t = document.querySelector("#hint_trigger").getBoundingClientRect(); return w.bottom <= t.top; })()'));
        self::assertSame('rgba(0, 0, 0, 0)', $this->read('getComputedStyle(document.querySelector("#hint_wrapper")).backgroundColor'));

        $this->press(WebDriverKeys::ESCAPE);
        $this->waitUntil('!document.querySelector("#hint_wrapper").matches(":popover-open")');
    }

    #[DataProvider('modes')]
    public function testACarouselMovesAtItsButtonAndAtTheArrows(string $page): void
    {
        $forward = $this->isRightToLeft($page) ? WebDriverKeys::ARROW_LEFT : WebDriverKeys::ARROW_RIGHT;

        $this->open($page);
        $this->waitUntil('!document.querySelector("[data-slot=carousel-next]").hidden');
        $this->click('[data-slot=carousel-next]');
        $this->waitUntil('Math.abs(document.querySelector("[data-slot=carousel-content]").scrollLeft) > 0');

        $position = $this->read('Math.abs(document.querySelector("[data-slot=carousel-content]").scrollLeft)');
        self::assertIsNumeric($position);

        $this->focus('[data-slot=carousel-content]');
        $this->press($forward);
        $this->waitUntil(\sprintf('Math.abs(document.querySelector("[data-slot=carousel-content]").scrollLeft) > %F', $position));

        self::assertSame(['1 of 3', '2 of 3', '3 of 3'], $this->read('[...document.querySelectorAll("#carousel [data-slot=carousel-item]")].map((slide) => slide.getAttribute("aria-label"))'));
    }

    /**
     * At the last slide, the button just pressed keeps the focus: it is announced as unavailable, and looks it.
     */
    #[DataProvider('modes')]
    public function testTheButtonOfACarouselKeepsTheFocusAtTheLastSlide(string $page): void
    {
        $next = 'document.querySelector("#carousel [data-slot=carousel-next]")';

        $this->open($page);
        $this->waitUntil('!'.$next.'.hidden');
        $this->focus('#carousel [data-slot=carousel-next]');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector("#carousel [data-slot=carousel-previous]").ariaDisabled === "false"');
        $this->perform('(() => { const list = document.querySelector("#carousel [data-slot=carousel-content]"); list.scrollTo({left: (getComputedStyle(list).direction === "rtl" ? -1 : 1) * list.scrollWidth, behavior: "instant"}); })()');
        $this->waitUntil($next.'.ariaDisabled === "true"');

        $this->press(WebDriverKeys::ENTER);
        self::assertSame([true, false, true], $this->read('[document.activeElement === '.$next.', '.$next.'.disabled, Number(getComputedStyle('.$next.').opacity) < 1]'));
    }

    /**
     * The skip link is the first stop of the keyboard, shown with the focus, and leads to the main content (WCAG 2.4.1).
     */
    #[DataProvider('modes')]
    public function testASkipLinkShowsAtTheFirstTabAndLeadsToTheMainContent(string $page): void
    {
        $this->open($page);
        self::assertSame(1, $this->read('Math.round(document.querySelector(".isSkipLink").getBoundingClientRect().width)'));

        $this->press(WebDriverKeys::TAB);
        $this->waitForFocus('.isSkipLink');
        self::assertGreaterThan(1, $this->read('document.querySelector(".isSkipLink").getBoundingClientRect().width'));

        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('location.hash === "#main"');
    }

    /**
     * Under reduced motion, by the system or by `data-motion="reduce"` on the root, a scroll-driven animation is at its
     * end before any scroll, and the animations of a view transition last next to nothing.
     */
    public function testReducedMotionStopsScrollDrivenAnimationsAndViewTransitions(): void
    {
        $this->emulate([['name' => 'prefers-reduced-motion', 'value' => 'reduce']]);

        try {
            $this->assertMotionStops();
        } finally {
            $this->emulate();
        }

        $this->open('index.html');
        $this->perform('document.documentElement.dataset.motion = "reduce"');
        $this->assertMotionStops(false);
    }

    #[DataProvider('modes')]
    public function testAnAnimatedHeadlineMovesToTheNextWordAndPauses(string $page): void
    {
        $this->open($page);
        $this->waitUntil('!document.querySelector(".isRevealToggle").hidden');
        $this->waitUntil('document.querySelector(".isReveal .isCurrent").textContent !== "sites"');

        $this->focus('.isRevealToggle');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector(".isRevealToggle").textContent === "Play animation"');
    }

    #[DataProvider('modes')]
    public function testASwitchTogglesAtTheSpaceBar(string $page): void
    {
        $this->open($page);
        $this->focus('#switch');
        $this->press(WebDriverKeys::SPACE);
        $this->waitUntil('document.querySelector("#switch").checked');
    }

    #[DataProvider('modes')]
    public function testATooltipDrawsItsArrowOnTheSideItWentTo(string $page): void
    {
        $this->open($page);
        $this->focus('#hint_trigger');
        $this->waitUntil('document.querySelector("#hint_wrapper").matches(":popover-open")');

        self::assertSame('rgba(0, 0, 0, 0)', $this->read('getComputedStyle(document.querySelector("#hint_wrapper"), "::backdrop").backgroundColor'), 'a tooltip does not dim the page');
        self::assertSame(['bottom'], $this->arrows());

        $this->perform('document.querySelector("#hint").style.cssText = "position: fixed; inset: 0 auto auto 50%"');
        $this->assertStandsBy('#hint_wrapper', '#hint_trigger', 'bottom');
        self::assertSame(['top'], $this->arrows(), 'the arrow turns over with the bubble');
    }

    #[DataProvider('modes')]
    public function testTheArrowOfATooltipStaysOnItsTriggerWhenTheBubbleIsPushedBack(string $page): void
    {
        $this->open($page);
        $this->perform('document.querySelector("#hint_content").firstChild.data = "Explained at such length that the bubble is wide"; document.querySelector("#hint").style.cssText = "position: fixed; inset-block-start: 50%; inset-inline-end: 0"');
        $this->focus('#hint_trigger');
        $this->assertStandsBy('#hint_wrapper', '#hint_trigger', 'top');
        self::assertSame(['bottom'], $this->arrows());
    }

    #[DataProvider('modes')]
    public function testATreeMovesAtTheKeyboardAndFolds(string $page): void
    {
        $forward = $this->isRightToLeft($page) ? WebDriverKeys::ARROW_LEFT : WebDriverKeys::ARROW_RIGHT;
        $back = $this->isRightToLeft($page) ? WebDriverKeys::ARROW_RIGHT : WebDriverKeys::ARROW_LEFT;

        $this->open($page);

        self::assertSame([0, -1, -1, -1, -1], $this->read('[...document.querySelectorAll("#tree [role=treeitem]")].map((item) => item.tabIndex)'));

        $this->focus('#docs');
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitForFocus('#report');
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitForFocus('#notes');
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitForFocus('#photos');
        $this->press(WebDriverKeys::ARROW_UP);
        $this->waitForFocus('#notes');
        $this->press($forward);
        $this->waitUntil('document.querySelector("#notes").getAttribute("aria-expanded") === "true"');
        $this->press($forward);
        $this->waitForFocus('#deep');
        $this->press($back);
        $this->waitForFocus('#notes');
        $this->press($back);
        $this->waitUntil('document.querySelector("#notes").getAttribute("aria-expanded") === "false"');

        self::assertSame('none', $this->read('getComputedStyle(document.querySelector("#notes > [data-slot=tree-group]")).display'));

        $this->press(WebDriverKeys::SPACE);
        $this->waitUntil('document.querySelector("#notes").getAttribute("aria-selected") === "true"');
    }

    #[DataProvider('modes')]
    public function testADatePickerOpensOnItsDateAndChoosesAtTheKeyboard(string $page): void
    {
        $forward = $this->isRightToLeft($page) ? WebDriverKeys::ARROW_LEFT : WebDriverKeys::ARROW_RIGHT;

        $this->open($page);
        $this->waitUntil('!document.querySelector("[data-slot=date-picker-trigger]").hidden');
        $this->focus('[data-slot=date-picker-trigger]');
        $this->press(WebDriverKeys::ENTER);
        $this->waitForFocus('[data-date="2026-03-15"]');

        self::assertSame('March 2026', $this->read('document.querySelector("[data-slot=date-picker-heading]").textContent'));
        self::assertTrue($this->read('document.querySelector("[data-date=\'2026-03-01\']").disabled'));

        $this->press($forward);
        $this->waitForFocus('[data-date="2026-03-16"]');
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitForFocus('[data-date="2026-03-23"]');
        $this->press(WebDriverKeys::PAGE_DOWN);
        $this->waitForFocus('[data-date="2026-04-23"]');

        self::assertSame('April 2026', $this->read('document.querySelector("[data-slot=date-picker-heading]").textContent'));

        $this->press(WebDriverKeys::ENTER);
        $this->waitForFocus('[data-slot=date-picker-trigger]');

        self::assertSame('2026-04-23', $this->read('document.querySelector("#start").value'));
        self::assertFalse($this->read('document.querySelector("#start-panel").matches(":popover-open")'));
    }

    /**
     * A range at the keyboard: two months side by side, the start chosen, the end previewed on the other month as the
     * focus goes there, then chosen; the fields filled, the end never before the start, the focus given back.
     */
    #[DataProvider('modes')]
    public function testADateRangeIsChosenAtTheKeyboardAcrossTwoMonths(string $page): void
    {
        $forward = $this->isRightToLeft($page) ? WebDriverKeys::ARROW_LEFT : WebDriverKeys::ARROW_RIGHT;

        $this->open($page);
        $this->waitUntil('!document.querySelector("#range [data-slot=date-picker-trigger]").hidden');
        $this->focus('#range [data-slot=date-picker-trigger]');
        $this->press(WebDriverKeys::ENTER);
        $this->waitForFocus('#stay-panel [data-date="2026-03-15"]');

        self::assertSame(['March 2026', 'April 2026'], $this->read('[...document.querySelectorAll("#stay-panel [data-slot=date-picker-heading]")].map((heading) => heading.textContent)'));
        self::assertSame('end', $this->read('document.querySelector("#stay-panel [data-date=\'2026-03-18\']").dataset.range'));
        self::assertSame('true', $this->read('document.querySelector("#stay-panel [data-date=\'2026-03-16\']").parentElement.getAttribute("aria-selected")'));

        $this->press($forward);
        $this->waitForFocus('#stay-panel [data-date="2026-03-16"]');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector("#stay-panel [data-date-picker-target=\'status\']").textContent.endsWith("start of the range")');

        self::assertTrue($this->read('document.querySelector("#stay-panel").matches(":popover-open")'));

        $this->press(WebDriverKeys::PAGE_DOWN);
        $this->waitForFocus('#stay-panel [data-date="2026-04-16"]');

        self::assertSame(['March 2026', 'April 2026'], $this->read('[...document.querySelectorAll("#stay-panel [data-slot=date-picker-heading]")].map((heading) => heading.textContent)'));
        self::assertSame('end', $this->read('document.activeElement.dataset.range'));
        self::assertSame('Thursday, April 16, 2026, end of the range', $this->read('document.activeElement.getAttribute("aria-label")'));
        self::assertSame(1, $this->read('document.querySelectorAll("#stay-panel [data-date][tabindex=\'0\']").length'));

        $this->press(WebDriverKeys::ENTER);
        $this->waitForFocus('#range [data-slot=date-picker-trigger]');

        self::assertSame('2026-03-16', $this->read('document.querySelector("#stay").value'));
        self::assertSame('2026-04-16', $this->read('document.querySelector("#stay-end").value'));
        self::assertSame('2026-03-16', $this->read('document.querySelector("#stay-end").min'));
        self::assertFalse($this->read('document.querySelector("#stay-panel").matches(":popover-open")'));

        $this->press(WebDriverKeys::ENTER);
        $this->waitForFocus('#stay-panel [data-date="2026-03-16"]');
        $this->press(WebDriverKeys::ESCAPE);
        $this->waitForFocus('#range [data-slot=date-picker-trigger]');
    }

    /**
     * axe-core on the range, closed, open, and halfway through a choice, in clear, in dark and right to left.
     */
    #[DataProvider('modes')]
    public function testADateRangePassesAxe(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));

        self::assertSame([], $this->axe('#range'));

        $this->waitUntil('!document.querySelector("#range [data-slot=date-picker-trigger]").hidden');
        $this->focus('#range [data-slot=date-picker-trigger]');
        $this->press(WebDriverKeys::ENTER);
        $this->waitForFocus('#stay-panel [data-date="2026-03-15"]');

        self::assertSame([], $this->axe('#range'));

        $this->press(WebDriverKeys::ENTER);
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitForFocus('#stay-panel [data-date="2026-03-22"]');

        self::assertSame([], $this->axe('#range'));
    }

    /**
     * The scene of an example turns dark or light at its own radio buttons, the page as it was; text and surface follow.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testTheSceneOfAPreviewHasASchemeOfItsOwn(string $page): void
    {
        $this->open($page);
        $this->waitUntil('!document.querySelector("#scene .isThemeSwitcher").hidden');
        $before = $this->read('document.documentElement.dataset.theme');
        $stage = '(() => { const style = getComputedStyle(document.querySelector("#scene-stage")); return [style.backgroundColor, style.color]; })()';
        $clear = $this->read($stage);
        self::assertIsArray($clear);
        $this->focus('#scene [name="scene-theme"]:checked');
        $this->press(WebDriverKeys::ARROW_RIGHT);
        $this->waitUntil('document.querySelector("#scene-stage").dataset.theme === "dark"');
        $dark = $this->read($stage);
        self::assertIsArray($dark);

        self::assertNotSame($clear[0], $dark[0]);
        self::assertNotSame($clear[1], $dark[1]);
        self::assertSame($before, $this->read('document.documentElement.dataset.theme'));
        self::assertNull($this->read('localStorage.getItem("theme")'));
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));
        self::assertSame([], $this->axe('#previews'));
    }

    /**
     * The page in the frame answers to the width given by the buttons, by the keys and by a drag, and takes the scheme.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testAFramedPreviewIsResizedAtItsButtonsByTheKeysAndByADrag(string $page): void
    {
        $this->open($page);
        $this->waitUntil('!document.querySelector("#framed [role=separator]").hidden');
        $width = 'Math.round(document.querySelector("#framed-frame").getBoundingClientRect().width)';
        $columns = 'getComputedStyle(document.querySelector("#framed-frame").contentDocument.querySelector("main")).gridTemplateColumns.split(" ").length';
        $this->waitUntil('document.querySelector("#framed-frame").contentDocument?.querySelector("main") && 2 === '.$columns);
        $whole = $this->read($width);
        self::assertIsInt($whole);

        $this->click('#framed [data-preview-size-param="320"]');
        $this->waitUntil('320 === '.$width);
        $this->waitUntil('1 === '.$columns);
        self::assertSame(['320', '320 pixels', '320'], $this->read('["aria-valuenow", "aria-valuetext", "aria-valuemin"].map((name) => document.querySelector("#framed [role=separator]").getAttribute(name))'));

        $this->focus('#framed [role=separator]');
        $this->press($this->isRightToLeft($page) ? WebDriverKeys::ARROW_LEFT : WebDriverKeys::ARROW_RIGHT);
        $this->waitUntil('336 === '.$width);
        $this->press(WebDriverKeys::END);
        $this->waitUntil($whole.' === '.$width);
        self::assertSame('', $this->read('document.querySelector("#framed-frame").style.inlineSize'));

        // Over the frame, which would take the pointer were it not held by the handle.
        $this->drag('#framed [role=separator]', $this->isRightToLeft($page) ? 200 : -200);
        $this->waitUntil(($whole - 200).' === '.$width);

        self::assertSame('', $this->read('document.querySelector("#framed-frame").style.pointerEvents'));
        self::assertGreaterThanOrEqual(24, $this->read('document.querySelector("#framed [role=separator]").getBoundingClientRect().width'));

        $this->click('#framed [data-preview-size-param="0"]');
        $scheme = 'document.querySelector("#framed-frame").contentDocument.documentElement.dataset.theme';
        self::assertSame($this->read('document.querySelector("#framed-stage").dataset.theme'), $this->read($scheme));
        $this->focus('#framed [name="framed-theme"]:checked');
        $before = $this->read($scheme);
        $this->press(WebDriverKeys::ARROW_RIGHT);
        $this->waitUntil(json_encode($before, \JSON_THROW_ON_ERROR).' !== '.$scheme);
    }

    /**
     * A drag with the mouse, across, in one command: between two, the driver forgets that the button is down.
     */
    private function drag(string $selector, int $across): void
    {
        $this->perform(\sprintf('document.querySelector(%s).scrollIntoView({block: "center"})', json_encode($selector, \JSON_THROW_ON_ERROR)));
        $at = $this->read(\sprintf('(() => { const box = document.querySelector(%s).getBoundingClientRect(); return [Math.round(box.left + box.width / 2), Math.round(box.top + box.height / 2)]; })()', json_encode($selector, \JSON_THROW_ON_ERROR)));
        self::assertIsArray($at);
        $driver = $this->browser()->getWebDriver();
        self::assertInstanceOf(RemoteWebDriver::class, $driver);
        $driver->execute(DriverCommand::ACTIONS, ['actions' => [[
            'type' => 'pointer',
            'id' => 'mouse',
            'parameters' => ['pointerType' => 'mouse'],
            'actions' => [
                ['type' => 'pointerMove', 'duration' => 0, 'x' => $at[0], 'y' => $at[1]],
                ['type' => 'pointerDown', 'button' => 0],
                ['type' => 'pointerMove', 'duration' => 100, 'origin' => 'pointer', 'x' => $across, 'y' => 0],
                ['type' => 'pointerUp', 'button' => 0],
            ],
        ]]]);
    }

    /**
     * A choice renders the scene and the code again and says so, the focus on its control; a page that is gone leaves the
     * scene as it was. A script of the page asked for never runs.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testAPlaygroundRendersItsExampleAgainAtEachChoice(string $page): void
    {
        $this->open($page);
        $this->focus('#try-variant');
        $this->perform('(() => { const select = document.querySelector("#try-variant"); select.value = "danger"; select.dispatchEvent(new Event("change", {bubbles: true})); })()');
        $this->waitUntil('document.querySelector("#try [role=status]").textContent === "Example updated"');

        self::assertSame(['Delete', '<twig:Button variant="danger">Delete</twig:Button>', 'try-variant', false, null], $this->read('[document.querySelector("#try-example-stage button").textContent, document.querySelector("#try-example-code").textContent, document.activeElement.id, document.querySelector("#try-example-stage").hasAttribute("aria-busy"), window.ran ?? null]'));

        $this->click('#missing-disabled');
        $this->waitUntil('document.querySelector("#missing [role=status]").textContent !== ""');

        self::assertSame(['The example could not be updated.', 'Stay'], $this->read('[document.querySelector("#missing [role=status]").textContent, document.querySelector("#missing-example-stage").textContent.trim()]'));
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));
        self::assertSame([], $this->axe('#playgrounds'));
    }

    /**
     * On the narrowest screen, that of a page enlarged to 400%, nothing scrolls across.
     */
    #[DataProvider('modes')]
    public function testThePreviewsAndTheBillboardFitTheNarrowestScreen(string $page): void
    {
        $this->browser()->manage()->window()->setSize(new WebDriverDimension(320, 800));

        try {
            $this->open($page);
            $this->waitUntil('!document.querySelector("#framed [role=separator]").hidden');

            self::assertSame([], $this->read('[...document.querySelectorAll("#previews *, #playgrounds *, #billboard *")].filter((part) => !part.closest("pre") && !part.matches(".isVisuallyHidden, [data-slot=toggle-input]") && (part.getBoundingClientRect().right > document.documentElement.clientWidth + 1 || part.getBoundingClientRect().left < -1)).map((part) => part.outerHTML.slice(0, 80))'));
        } finally {
            $this->browser()->manage()->window()->setSize(new WebDriverDimension(1280, 800));
        }
    }

    public function testACutTextShowsWholeWhileItsLinkHasTheFocus(): void
    {
        $this->open('index.html');
        $height = 'document.querySelector("#truncated").getBoundingClientRect().height';
        $cut = $this->read($height);
        self::assertTrue($this->read('document.querySelector("#truncated").scrollHeight > document.querySelector("#truncated").clientHeight'));
        // The focus of a script shows its ring only once the keyboard was used.
        $this->press(WebDriverKeys::TAB);
        $this->focus('#truncated a');

        self::assertGreaterThan($cut, $this->read($height));
    }

    public function testTheUtilitiesMoveNothingWhereMotionIsReduced(): void
    {
        $names = '["#attention", "#enter"].map((selector) => getComputedStyle(document.querySelector(selector)).animationName)';
        $this->open('index.html');
        self::assertSame(['phil-attention', 'phil-enter'], $this->read($names));

        $this->emulate([['name' => 'prefers-reduced-motion', 'value' => 'reduce']]);

        try {
            $this->open('index.html');
            self::assertSame(['none', 'none'], $this->read($names));
            self::assertSame('1', $this->read('getComputedStyle(document.querySelector("#enter")).opacity'));
            $this->press(WebDriverKeys::TAB);
            $this->focus('#lift');
            self::assertSame('none', $this->read('getComputedStyle(document.querySelector("#lift")).translate'));
        } finally {
            $this->emulate();
        }
    }

    /**
     * axe-core on every section of the page, where `PageOfRecipesTest` finds every recipe of the kit, as it is first
     * shown; in clear, in dark and right to left. What opens is audited open by the test of its recipe.
     */
    #[DataProvider('modes')]
    public function testEveryRecipePassesAxe(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));
        $sections = $this->read('[...document.querySelectorAll("main > section")].map((section) => section.id)');
        self::assertIsArray($sections);
        // What a controller this page does not start would show: the schemes to choose, the notice of a draft.
        $this->perform('document.querySelectorAll("#others [hidden]").forEach((part) => { part.hidden = false; })');
        $violations = [];

        foreach ($sections as $section) {
            self::assertIsString($section);
            $violations[$section] = $this->axe('#'.$section);
        }

        self::assertSame([], array_filter($violations));
    }

    /**
     * The contrast of the text of every control under the pointer, pressed and focused, each state forced on all of them
     * through the DevTools protocol; in clear, in dark and right to left.
     */
    #[DataProvider('modes')]
    public function testEachStateKeepsTheContrastOfItsText(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));
        $this->perform('const style = document.createElement("style"); style.textContent = "*, ::before, ::after { transition: none !important; }"; document.head.append(style)');
        $fill = 'getComputedStyle(document.querySelector("#button-primary")).backgroundColor';
        $rest = $this->read($fill);
        self::assertIsString($rest);
        $fills = [$rest];

        foreach ([['hover'], ['hover', 'active'], ['focus', 'focus-visible']] as $states) {
            $this->force($states);
            $shown = $this->read($fill);
            self::assertIsString($shown);
            $fills[] = $shown;

            self::assertSame([], $this->axe('main', ['color-contrast']), implode(' and ', $states));
        }

        self::assertCount(3, array_unique($fills), 'the pointer and the press each change the fill, the focus does not');
    }

    /**
     * A toggle that is on has an edge at 3:1 on the surface, not its quiet fill alone (WCAG 1.4.11).
     */
    #[DataProvider('modes')]
    public function testAToggleThatIsOnHasTheLoudEdgeOfTheBrand(string $page): void
    {
        $this->open($page);
        $this->perform('const probe = document.createElement("i"); probe.style.cssText = "color: var(--phil-color-brand-border-loud); transition: none"; document.body.append(probe); window.edge = getComputedStyle(probe).color');

        self::assertTrue($this->read('getComputedStyle(document.querySelector("#align [data-slot=toggle-group-item]:has(:checked)")).borderTopColor === window.edge'));
        self::assertFalse($this->read('getComputedStyle(document.querySelector("#align [data-slot=toggle-group-item]:not(:has(:checked))")).borderTopColor === window.edge'));
    }

    /**
     * A selected row of a table or of a tree has an edge at 3:1, moves nothing when it takes it, and still shows the
     * focus ring apart from that edge (WCAG 1.4.11).
     */
    #[DataProvider('modes')]
    public function testASelectedRowHasTheLoudEdgeOfTheBrand(string $page): void
    {
        $this->open($page);
        $this->perform('const probe = document.createElement("i"); probe.style.transition = "none"; document.body.append(probe); const colour = (token) => { probe.style.color = `var(${token})`; return getComputedStyle(probe).color; }; window.edge = colour("--phil-color-brand-border-loud"); window.ring = colour("--phil-color-focus"); window.row = document.querySelector("#rest tbody tr"); window.report = document.querySelector("#report"); window.look = (element, property) => getComputedStyle(element)[property]; window.boxes = () => JSON.stringify([...document.querySelectorAll("#rest [data-slot=table] tr, #tree [data-slot=tree-row]")].map((row) => row.getBoundingClientRect())); window.before = window.boxes(); window.row.setAttribute("aria-selected", "true"); window.report.setAttribute("aria-selected", "true")');

        self::assertTrue($this->read('look(row, "outlineStyle") === "solid" && look(row, "outlineColor") === edge'), 'the row of the table');
        self::assertTrue($this->read('look(report.querySelector("[data-slot=tree-row]"), "borderTopStyle") === "solid" && look(report.querySelector("[data-slot=tree-row]"), "borderTopColor") === edge'), 'the row of the tree');
        self::assertFalse($this->read('look(document.querySelector("#photos > [data-slot=tree-row]"), "borderTopColor") === edge'), 'another row of the tree');
        self::assertTrue($this->read('boxes() === before'), 'nothing moves');

        $this->focus('#docs');
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitForFocus('#report');
        self::assertSame(['solid', '-4px'], $this->read('[look(report.querySelector("[data-slot=tree-row]"), "outlineStyle"), look(report.querySelector("[data-slot=tree-row]"), "outlineOffset")]'), 'the ring inside the edge');
        $this->perform('window.report.setAttribute("aria-selected", "false"); window.row.tabIndex = 0; window.row.focus()');
        self::assertSame('-2px', $this->read('(() => { report.focus(); const offset = look(report.querySelector("[data-slot=tree-row]"), "outlineOffset"); row.focus(); return offset; })()'), 'the ring of a row that is not selected');
        self::assertTrue($this->read('row.matches(":focus-visible") && look(row, "outlineColor") === ring'), 'the ring of the row of the table');

        $this->perform('window.row.blur(); window.row.setAttribute("aria-selected", "false")');
        self::assertSame('none', $this->read('look(row, "outlineStyle")'));
        self::assertFalse($this->read('look(report.querySelector("[data-slot=tree-row]"), "borderTopColor") === edge'));
    }

    /**
     * The stripes leave its fill to a selected row, and keep theirs for the others.
     */
    #[DataProvider('modes')]
    public function testASelectedRowKeepsItsFillAmongStripes(string $page): void
    {
        $this->open($page);
        $this->perform('const body = document.querySelector("#rest tbody"); body.closest("table").classList.add("isStriped"); for (let copy = 0; copy < 3; copy++) { body.append(body.firstElementChild.cloneNode(true)); } window.rows = [...body.children]; window.rows[0].setAttribute("aria-selected", "true"); window.rows[1].setAttribute("aria-selected", "true"); window.fill = (row) => getComputedStyle(row).backgroundColor');

        self::assertTrue($this->read('fill(rows[1]) === fill(rows[0])'), 'two selected rows, one of them striped');
        self::assertFalse($this->read('fill(rows[3]) === fill(rows[2]) || fill(rows[3]) === fill(rows[1])'), 'a striped row that is not selected');
    }

    /**
     * Where the system forces its colours, every fill is dropped and every border drawn: what is on, current, chosen or
     * selected still differs from what is not, a gauge has an edge and a value, a swatch its colour.
     */
    #[DataProvider('forcedSchemes')]
    public function testAStateStillShowsWhereColoursAreForced(string $scheme): void
    {
        $this->emulate([['name' => 'forced-colors', 'value' => 'active'], ['name' => 'prefers-color-scheme', 'value' => $scheme]]);

        try {
            $this->open('index.html');
            $this->perform('const probe = document.createElement("i"); document.body.append(probe); window.system = (name) => { probe.style.color = name; return getComputedStyle(probe).color; }; window.look = (selector, property, pseudo) => getComputedStyle(document.querySelector(selector), pseudo)[property]; document.querySelector("#report").setAttribute("aria-selected", "true"); document.querySelector("#rest [data-slot=table] tr").setAttribute("aria-selected", "true"); document.querySelector("#rest [data-slot=table] tr").classList.add("isChosen")');

            foreach ([
                'a pressed button' => '#button-pressed',
                'a toggle that is on' => '#align [data-slot=toggle-group-item]:has(:checked)',
                'a reaction given' => '#others .isReaction[aria-pressed=true]',
                'the current page' => '#pagination-first [aria-current=page]',
                'a chosen row' => '.isChosen',
                'a chosen item of a tree' => '#report > [data-slot=tree-row]',
            ] as $what => $selector) {
                self::assertTrue($this->read(\sprintf('look(%1$s, "backgroundColor") === system("Highlight") && look(%1$s, "color") === system("HighlightText")', json_encode($selector, \JSON_THROW_ON_ERROR))), $what);
            }

            self::assertSame(['solid', true], $this->read('[look(".isChosen", "outlineStyle"), look(".isChosen", "outlineColor") === system("CanvasText")]'), 'the edge of a chosen row');
            self::assertSame(['solid', true, true], $this->read('[look("#report > [data-slot=tree-row]", "borderTopStyle"), look("#report > [data-slot=tree-row]", "borderTopColor") === system("Highlight"), look("#photos > [data-slot=tree-row]", "borderTopColor") === system("Canvas")]'), 'the edge of an item of a tree, chosen or not');
            self::assertTrue($this->read('look("[data-slot=stepper] > [aria-current=step]", "backgroundColor", "::before") === system("Highlight")'), 'the current step');
            self::assertTrue($this->read('look("#tabs [aria-selected=true]", "borderBlockEndColor") === system("Highlight") && look("#tabs [aria-selected=false]", "borderBlockEndColor") === system("Canvas")'), 'the tab shown');
            self::assertTrue($this->read('look("#native progress", "borderTopStyle") === "solid" && look("#native progress", "borderTopColor") === system("CanvasText")'), 'the edge of a gauge');
            self::assertSame(['rgb(153, 51, 102)', 'rgb(51, 102, 153)'], $this->read('[...document.querySelectorAll("#own [data-slot=color-picker-swatch]")].map((swatch) => getComputedStyle(swatch).backgroundColor)'), 'the swatches');
            self::assertSame(2, $this->read('new Set([...document.querySelectorAll("#bars [data-slot=chart-swatch]")].map((swatch) => getComputedStyle(swatch).backgroundColor)).size'), 'the legend of a chart');
            self::assertSame(5, $this->read('new Set([...document.querySelectorAll("#own [data-slot=activity-calendar-days] [data-slot=activity-calendar-day]")].map((day) => getComputedStyle(day).backgroundColor)).size'), 'the levels of a calendar');
            self::assertSame('rgba(0, 0, 0, 0)', $this->read('look("#button-busy", "color")'), 'the label under the ring of a busy button');

            $this->perform('const body = document.querySelector("#rest tbody"); body.append(body.firstElementChild.cloneNode(true)); body.lastElementChild.setAttribute("aria-selected", "true"); body.lastElementChild.classList.add("isStripedRow"); body.closest("table").classList.add("isStriped")');
            self::assertSame([true, true], $this->read('[look(".isStripedRow", "backgroundColor") === system("Highlight"), look(".isStripedRow", "color") === system("HighlightText")]'), 'a chosen row among stripes');
            $this->perform('document.querySelector(".isStripedRow").closest("table").classList.replace("isStriped", "hasHover")');
            $this->force(['hover']);
            self::assertSame([true, true], $this->read('[look(".isStripedRow", "backgroundColor") === system("Highlight"), look(".isStripedRow > *", "color") === system("HighlightText")]'), 'a chosen row under the pointer');
        } finally {
            $this->emulate();
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forcedSchemes(): iterable
    {
        yield 'dark on light' => ['light'];
        yield 'light on dark' => ['dark'];
    }

    /**
     * axe-core on each colour and look of `Button`, a link, a busy, a pressed and an icon button, then on each `Alert`,
     * with and without a role, and on `Time` once written again in the reader's zone; in clear, in dark and right to
     * left.
     */
    #[DataProvider('modes')]
    public function testTheButtonsTheAlertsAndTheTimesPassAxe(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));

        self::assertSame([], $this->axe('#buttons'));
        self::assertSame([], $this->axe('#alerts'));
        $this->waitUntil('document.querySelector("#time-local").textContent.includes("votre heure")');
        self::assertSame([], $this->axe('#times'));
    }

    /**
     * On the first page, the link to the previous one keeps its place, says it is disabled and is passed over by Tab.
     */
    #[DataProvider('modes')]
    public function testThePaginationPassesAxeAndItsEndIsPassedOver(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));

        self::assertSame([], $this->axe('#pages'));
        self::assertSame(['link', 'true', false], $this->read('(() => { const end = document.querySelector("#page-previous"); end.focus(); return [end.getAttribute("role"), end.getAttribute("aria-disabled"), document.activeElement === end]; })()'));

        $this->focus('#page-two');
        $this->press(WebDriverKeys::TAB);
        $this->waitForFocus('#page-next');
    }

    /**
     * An alert takes the role the page gives, none of itself: a notice rendered with the page is read in its flow, a
     * status speaks politely, and only the urgent one interrupts; a dangerous colour is no role.
     */
    public function testTheRolesOfTheAlertsAreThoseThePageGives(): void
    {
        $this->open('index.html');

        self::assertEquals(
            ['alert-neutral' => null, 'alert-primary' => null, 'alert-success' => 'status', 'alert-warning' => null, 'alert-danger' => 'alert', 'alert-icon' => null],
            $this->read('Object.fromEntries([...document.querySelectorAll("#alerts [data-slot=alert]")].map((alert) => [alert.id, alert.getAttribute("role")]))'),
        );
        self::assertSame(['status', 'alert'], $this->read('[...document.querySelectorAll("#alerts [role]")].map((alert) => alert.getAttribute("role"))'));
        self::assertSame(1, $this->read('document.querySelectorAll("#main [data-slot=alert][role=alert]").length'));
    }

    /**
     * Without a class, the alert is dressed by its slot: the loud rule on its start side, the tone of its colour, an icon
     * in a column; the primary button by its element, each other colour by its class.
     */
    #[DataProvider('modes')]
    public function testTheButtonsAndTheAlertsAreDressedWithoutAClassOfTheirOwn(string $page): void
    {
        $this->open($page);
        $start = $this->isRightToLeft($page) ? 'Right' : 'Left';

        self::assertFalse($this->read('document.querySelector("#alert-neutral").hasAttribute("class") || document.querySelector("#alert-neutral [data-slot=alert-title]").hasAttribute("class") || document.querySelector("#button-primary").hasAttribute("class")'));
        self::assertGreaterThan(
            $this->read('parseFloat(getComputedStyle(document.querySelector("#alert-neutral")).borderTopWidth)'),
            $this->read(\sprintf('parseFloat(getComputedStyle(document.querySelector("#alert-neutral")).border%sWidth)', $start)),
        );
        self::assertNotSame(
            $this->read('getComputedStyle(document.querySelector("#alert-neutral")).backgroundColor'),
            $this->read('getComputedStyle(document.querySelector("#alert-danger")).backgroundColor'),
        );
        self::assertSame('grid', $this->read('getComputedStyle(document.querySelector("#alert-icon")).display'));
        self::assertSame('0px', $this->read('getComputedStyle(document.querySelector("#alert-neutral > :last-child")).marginBlockEnd'));

        self::assertSame(6, $this->read('new Set(["primary", "secondary", "success", "warning", "danger", "neutral"].map((variant) => getComputedStyle(document.querySelector(`#button-${variant}`)).backgroundColor)).size'), 'each colour of the vocabulary its own fill');
        self::assertNotSame('rgba(0, 0, 0, 0)', $this->read('getComputedStyle(document.querySelector("#button-primary")).backgroundColor'));
        self::assertSame(
            $this->read('getComputedStyle(document.querySelector("#button-primary")).minHeight'),
            $this->read('getComputedStyle(document.querySelector("#button-as-link")).minHeight'),
        );
    }

    /**
     * A busy button says so to assistive technologies and shows a spinner over its label, but stays enabled: it keeps
     * the focus and its name.
     */
    #[DataProvider('modes')]
    public function testABusyButtonKeepsItsFocusAndItsName(string $page): void
    {
        $this->open($page);
        $this->focus('#button-busy');
        $this->waitForFocus('#button-busy');

        self::assertSame(['true', false, 'Sending'], $this->read('[document.querySelector("#button-busy").getAttribute("aria-busy"), document.querySelector("#button-busy").disabled, document.querySelector("#button-busy").textContent.trim()]'));
        self::assertNotSame('none', $this->read('getComputedStyle(document.querySelector("#button-busy"), "::after").content'));
        self::assertSame('rgba(0, 0, 0, 0)', $this->read('getComputedStyle(document.querySelector("#button-busy")).color'));
    }

    /**
     * A time is written whole by the server, its zone named, and with `isLocal` written again in the reader's zone and
     * said so, in the language of the page.
     */
    #[DataProvider('modes')]
    public function testATimeIsWrittenAgainInTheZoneOfTheReader(string $page): void
    {
        $this->open($page);

        self::assertSame('2026-12-20', $this->read('document.querySelector("#time-date").getAttribute("datetime")'));
        $zone = $this->read('document.querySelector("#time-zone").textContent');
        self::assertIsString($zone);
        self::assertStringContainsString('EST', $zone);
        $this->waitUntil('document.querySelector("#time-local").textContent.includes("votre heure")');
        self::assertSame('fr', $this->read('document.querySelector("#time-local").lang'));
        self::assertSame('2026-12-20T14:30:00-05:00', $this->read('document.querySelector("#time-local").getAttribute("datetime")'));
    }

    /**
     * axe-core on an error summary over a field of each control the `for` of `Field` ties to it, in clear, in dark and
     * right to left; a link of the summary focuses its control, the first radio button of a group, the trigger of a
     * select.
     */
    #[DataProvider('modes')]
    public function testAnErrorSummaryAndTheFieldsItLeadsToPassAxe(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));

        self::assertSame([], $this->axe('#errors'));
        self::assertSame('errors-guests-error', $this->read('document.querySelector("#errors-guests").getAttribute("aria-describedby")'));
        self::assertSame('true', $this->read('document.querySelector("#errors-fruit").getAttribute("aria-invalid")'));

        $this->click('#errors-summary a[href="#errors-plan-monthly"]');
        $this->waitForFocus('#errors-plan-monthly');
        $this->click('#errors-summary a[href="#errors-fruit"]');
        $this->waitForFocus('#errors-fruit');
    }

    /**
     * The legend of a set taller than the screen, on a page that scrolls smoothly and under a sticky header.
     */
    #[DataProvider('modes')]
    public function testAnErrorSummaryNeverFocusesAControlOutOfTheScreen(string $page): void
    {
        $this->open($page);
        $this->perform('document.documentElement.style.scrollPaddingTop = "60px"; document.querySelector("#errors-plan-monthly").closest("fieldset").querySelector("legend").style.marginBottom = "150vh";');

        foreach (['#errors-plan-monthly', '#errors-email'] as $control) {
            // The page scrolls smoothly once the link is in view, so that no earlier scroll is still under way.
            $this->perform('document.documentElement.style.scrollBehavior = "auto"');
            $this->focus(\sprintf('#errors-summary a[href="%s"]', $control));
            $this->perform('document.documentElement.style.scrollBehavior = "smooth"');
            $this->press(WebDriverKeys::ENTER);
            $this->waitForFocus($control);

            // Within a pixel: the page scrolls by whole ones.
            self::assertTrue($this->read('(({top, bottom}) => top >= -1 && bottom <= innerHeight + 1)(document.activeElement.getBoundingClientRect())'), $control);
        }

        self::assertEqualsWithDelta(60, $this->read('document.activeElement.labels[0].getBoundingClientRect().top'), 1, 'a caption beside its control stays at the top');
    }

    #[DataProvider('modes')]
    public function testANumberInputStopsAtItsLimits(string $page): void
    {
        $this->open($page);
        $this->waitUntil('!document.querySelector("[data-slot=number-input-step]").hidden');
        $this->click('[aria-label="Increase"]');
        $this->waitUntil('document.querySelector("#guests").value === "3"');

        self::assertSame('true', $this->read('document.querySelector("[aria-label=Increase]").getAttribute("aria-disabled")'));
        self::assertTrue($this->read('document.activeElement === document.querySelector("[aria-label=Increase]")'), 'the button that reaches the limit keeps the focus');
        self::assertTrue($this->disabledInTheAccessibilityTree('[aria-label="Increase"]'));
        self::assertFalse($this->disabledInTheAccessibilityTree('[aria-label="Decrease"]'));
    }

    #[DataProvider('modes')]
    public function testTheButtonsOfANumberInputStepAsItsArrowsDo(string $page): void
    {
        $this->open($page);
        $this->waitUntil('!document.querySelector("[data-slot=number-input-step]").hidden');

        // The step, the limits and the value of the field, whose steps the browser counts from its lowest value.
        foreach ([
            ['any', '', '', '1.1'],
            ['any', '', '', ''],
            ['any', '0.5', '30', '30'],
            ['any', '0.5', '30', '1.7'],
            ['12', '12', '30', '12'],
            ['12', '12', '30', '24'],
            ['0.1', '0', '1', '0.7'],
            ['5', '0', '', '7'],
            ['1', '1', '3', '9'],
            ['1', '1', '3', ''],
        ] as [$step, $min, $max, $value]) {
            foreach (['Increase' => WebDriverKeys::ARROW_UP, 'Decrease' => WebDriverKeys::ARROW_DOWN] as $name => $key) {
                $case = \sprintf('%s from "%s", step %s, from "%s" to "%s"', $name, $value, $step, $min, $max);
                $field = \sprintf('const field = document.querySelector("#guests"); Object.assign(field, %s); field.dispatchEvent(new Event("input", {bubbles: true}));', json_encode(['step' => $step, 'min' => $min, 'max' => $max, 'value' => $value], \JSON_THROW_ON_ERROR));
                $this->perform($field);
                $this->focus('#guests');
                $this->press($key);
                $expected = $this->read('document.querySelector("#guests").value');

                $this->perform($field);
                self::assertSame($expected === $value ? 'true' : 'false', $this->read(\sprintf('document.querySelector("[aria-label=%s]").getAttribute("aria-disabled")', $name)), $case);
                $this->perform('window.told = 0; document.querySelector("#guests").addEventListener("change", () => ++window.told, {once: true})');
                $this->click(\sprintf('[aria-label="%s"]', $name));
                self::assertSame($expected, $this->read('document.querySelector("#guests").value'), $case);
                self::assertSame($expected === $value ? 0 : 1, $this->read('window.told'), $case);
            }
        }

        // Without a step, a limit nearer than one is reached, where the arrows stop short of it.
        foreach (['Increase' => ['29.7', '30'], 'Decrease' => ['1.2', '0.5']] as $name => [$value, $limit]) {
            $this->perform(\sprintf('const field = document.querySelector("#guests"); Object.assign(field, {step: "any", min: "0.5", max: "30", value: "%s"}); field.dispatchEvent(new Event("input", {bubbles: true}));', $value));
            $this->click(\sprintf('[aria-label="%s"]', $name));
            self::assertSame($limit, $this->read('document.querySelector("#guests").value'));
            self::assertSame('true', $this->read(\sprintf('document.querySelector("[aria-label=%s]").getAttribute("aria-disabled")', $name)));
        }
    }

    #[DataProvider('modes')]
    public function testAColourPickerKeepsItsPartsInStep(string $page): void
    {
        $this->open($page);
        $this->waitUntil('!document.querySelector("[data-slot=color-picker-swatch]").hidden');

        self::assertSame('true', $this->read('document.querySelector("[aria-label=Blue]").getAttribute("aria-pressed")'));

        $this->click('[aria-label="Plum"]');
        $this->waitUntil('document.querySelector("[data-slot=color-picker-value]").value === "#993366"');

        self::assertSame('#993366', $this->read('document.querySelector("#accent").value'));
        self::assertSame('true', $this->read('document.querySelector("[aria-label=Plum]").getAttribute("aria-pressed")'));
    }

    #[DataProvider('modes')]
    public function testATagGoesAwayAndTheFocusStaysNearby(string $page): void
    {
        $this->open($page);
        $this->waitUntil('!document.querySelector("#tag-one [data-slot=tag-remove]").hidden');
        $this->focus('#tag-one [data-slot=tag-remove]');
        $this->press(WebDriverKeys::ENTER);
        $this->waitForFocus('#tag-two [data-slot=tag-remove]');

        self::assertNull($this->read('document.querySelector("#tag-one")'));
    }

    #[DataProvider('modes')]
    public function testAFileInputSievesWhatItIsGiven(string $page): void
    {
        $this->open($page);
        $this->perform('const t = new DataTransfer(); t.items.add(new File(["x"], "a.png")); t.items.add(new File(["x"], "b.txt")); const i = document.querySelector("#photos-field"); i.files = t.files; i.dispatchEvent(new Event("change", {bubbles: true}));');
        $this->waitUntil('document.querySelectorAll("[data-slot=file-input-item]").length === 1');

        self::assertSame(1, $this->read('document.querySelector("#photos-field").files.length'));
        self::assertStringContainsString('1', (string) json_encode($this->read('document.querySelector("[data-slot=file-input-error]").textContent')));
        self::assertFalse($this->read('document.querySelector("[data-slot=file-input-clear]").hidden'));
    }

    #[DataProvider('modes')]
    public function testABeforeAfterCutsWhereItsSliderStands(string $page): void
    {
        $this->open($page);
        $this->waitUntil('document.querySelector("#compare").style.getPropertyValue("--phil-before-after-position") === "30%"');
        $this->focus('#compare input');
        $this->press(WebDriverKeys::END);
        $this->waitUntil('document.querySelector("#compare").style.getPropertyValue("--phil-before-after-position") === "100%"');
    }

    #[DataProvider('modes')]
    public function testARelativeTimeSaysHowLongAgo(string $page): void
    {
        $this->open($page);
        $this->waitUntil('/^\\d+ years ago \\(Jan 1, 2020, 12:00.AM\\)$/.test(document.querySelector("#moment").textContent)');
    }

    public function testACopyButtonSaysWhatHappened(): void
    {
        $this->open('index.html');
        $this->waitUntil('!document.querySelector(".isCopyButtonTrigger").hidden');
        $this->click('.isCopyButtonTrigger');
        $this->waitUntil('document.querySelector(".isCopyButton [role=status]").textContent !== ""');
    }

    /**
     * A question waits for its answer: a click on the backdrop leaves it open, the cancel button has the focus, and
     * Escape, a request to close, dismisses it.
     */
    #[DataProvider('modes')]
    public function testAnAlertDialogStaysOpenOnAClickOutsideAndEscapeDismissesIt(string $page): void
    {
        $this->open($page);
        $this->click('#open-alert');
        $this->waitUntil('document.querySelector("#alert-dialog-erase").open');
        $this->waitForFocus('#alert-cancel');

        self::assertTrue($this->read('document.querySelector("#alert-dialog-erase").matches(":modal")'));
        $this->clickBeside('#alert-dialog-erase');
        self::assertTrue($this->read('document.querySelector("#alert-dialog-erase").open'));

        $this->press(WebDriverKeys::ESCAPE);
        $this->waitUntil('!document.querySelector("#alert-dialog-erase").open');
        $this->waitForFocus('#open-alert');

        $this->click('#open-alert');
        $this->waitUntil('document.querySelector("#alert-dialog-erase").open');
        $this->click('#alert-action');
        $this->waitUntil('!document.querySelector("#alert-dialog-erase").open');
        $this->waitUntil('document.querySelector("#open-alert").getAttribute("aria-expanded") === "false"');
    }

    /**
     * Radio buttons under the toggles: the arrows move the choice, and the pressed toggle and the focused one show.
     */
    #[DataProvider('modes')]
    public function testAToggleGroupMovesAtTheArrowsAndShowsWhatIsPressed(string $page): void
    {
        $forward = $this->isRightToLeft($page) ? WebDriverKeys::ARROW_LEFT : WebDriverKeys::ARROW_RIGHT;

        $this->open($page);
        $released = $this->read('getComputedStyle(document.querySelector("#align > label:nth-child(2)")).backgroundColor');
        $this->focus('#align input[value=left]');
        $this->press($forward);
        $this->waitUntil('document.querySelector("#align input[value=center]").checked');

        self::assertFalse($this->read('document.querySelector("#align input[value=left]").checked'));
        self::assertNotSame($released, $this->read('getComputedStyle(document.querySelector("#align > label:nth-child(2)")).backgroundColor'));
        self::assertNotSame('none', $this->read('getComputedStyle(document.querySelector("#align > label:nth-child(2)")).outlineStyle'));
    }

    #[DataProvider('modes')]
    public function testAToggleIsPressedAtTheSpaceBar(string $page): void
    {
        $this->open($page);
        $this->focus('#bold input');
        $this->press(WebDriverKeys::SPACE);
        $this->waitUntil('document.querySelector("#bold input").checked');

        self::assertSame('Bold', $this->read('document.querySelector("#bold input").labels[0].textContent.trim().replace("B", "").trim()'));
    }

    #[DataProvider('modes')]
    public function testARadioGroupAndAScrollAreaAnswerTheKeyboard(string $page): void
    {
        $this->open($page);
        $this->focus('#plan-free');
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitUntil('document.querySelector("#plan-pro").checked');

        $this->focus('#scroller');
        $this->press(WebDriverKeys::ARROW_DOWN);
        $this->waitUntil('document.querySelector("#scroller").scrollTop > 0');
    }

    /**
     * The series take their colour from a role, each its own, and the second line its dash; the drawing shrinks to a
     * phone.
     */
    #[DataProvider('modes')]
    public function testAChartColoursEachSeriesAndFitsAPhone(string $page): void
    {
        $this->open($page);

        self::assertNotSame(
            $this->read('getComputedStyle(document.querySelector("#bars [data-series=\'1\'] [data-slot=chart-bar]")).fill'),
            $this->read('getComputedStyle(document.querySelector("#bars [data-series=\'2\'] [data-slot=chart-bar]")).fill'),
        );
        self::assertSame('none', $this->read('getComputedStyle(document.querySelector("#lines [data-slot=chart-line][data-series=\'1\']")).strokeDasharray'));
        self::assertNotSame('none', $this->read('getComputedStyle(document.querySelector("#lines [data-slot=chart-line][data-series=\'2\']")).strokeDasharray'));

        $this->browser()->manage()->window()->setSize(new WebDriverDimension(375, 800));
        $this->open($page);

        self::assertSame([], $this->read('[...document.querySelectorAll("#native > *, #blocks > *")].filter((part) => part.getBoundingClientRect().right > document.documentElement.clientWidth + 1 || part.getBoundingClientRect().left < -1).map((part) => part.className)'));

        $this->browser()->manage()->window()->setSize(new WebDriverDimension(1280, 800));
    }

    #[DataProvider('modes')]
    public function testTheOwnRecipesFitAPhone(string $page): void
    {
        $this->browser()->manage()->window()->setSize(new WebDriverDimension(375, 800));
        $this->open($page);

        self::assertSame([], $this->read('[...document.querySelectorAll("#own > *")].filter((part) => part.getBoundingClientRect().right > document.documentElement.clientWidth + 1 || part.getBoundingClientRect().left < -1).map((part) => part.className)'));

        $this->browser()->manage()->window()->setSize(new WebDriverDimension(1280, 800));
    }

    /**
     * A picture wider than a phone shrinks to its container and keeps the ratio of its width and height.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testAnImageFitsAPhoneAtItsRatio(string $page): void
    {
        $this->browser()->manage()->window()->setSize(new WebDriverDimension(375, 800));
        $this->open($page);

        self::assertSame(
            ['block', true, true],
            $this->read('(() => { const image = document.querySelector("#photo"), box = image.getBoundingClientRect(), parent = image.closest("section").getBoundingClientRect(); return [getComputedStyle(image).display, box.width <= parent.width + 0.5, Math.abs(box.width / box.height - 2) < 0.02]; })()'),
        );

        $this->browser()->manage()->window()->setSize(new WebDriverDimension(1280, 800));
    }

    /**
     * Art direction: the source of a phone's media query on a phone, the fallback on a wide screen, each at its own ratio.
     */
    #[DataProvider('plainAndStrict')]
    public function testAPictureChoosesItsCropByTheWidthOfTheScreen(string $page): void
    {
        $this->browser()->manage()->window()->setSize(new WebDriverDimension(375, 800));
        $this->open($page);
        $this->perform('document.querySelector("#directed").scrollIntoView()');
        $this->waitUntil('document.querySelector("#directed").complete && document.querySelector("#directed").currentSrc');

        self::assertSame([true, 1], $this->read('(() => { const image = document.querySelector("#directed"), box = image.getBoundingClientRect(); return [image.currentSrc.includes("navy"), Math.round(box.width / box.height)]; })()'));

        $this->browser()->manage()->window()->setSize(new WebDriverDimension(1280, 800));
        $this->open($page);
        $this->perform('document.querySelector("#directed").scrollIntoView()');
        $this->waitUntil('document.querySelector("#directed").complete && document.querySelector("#directed").currentSrc');

        self::assertSame([true, 2], $this->read('(() => { const image = document.querySelector("#directed"), box = image.getBoundingClientRect(); return [image.currentSrc.includes("teal"), Math.round(box.width / box.height)]; })()'));
    }

    /**
     * A ratio of its own: the box kept square whatever the picture, the picture covering it, cropped on its left.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testAnImageKeepsItsRatioCoveredAndCropped(string $page): void
    {
        $this->open($page);

        self::assertSame([200, 200, 'cover', '0% 50%'], $this->read('(() => { const image = document.querySelector("#square"), box = image.getBoundingClientRect(), style = getComputedStyle(image); return [Math.round(box.width), Math.round(box.height), style.objectFit, style.objectPosition]; })()'));
    }

    /**
     * axe-core on the images: the gallery, its lightboxes closed and open, the picture with its variants and the logo,
     * against the rules of WCAG 2.2 A and AA, in clear, in dark and right to left.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testTheImagesPassAxe(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));

        self::assertSame([], $this->axe('#images'));

        $this->focus('[commandfor="lightbox-festival-1"]');
        $this->press(WebDriverKeys::ENTER);
        // Measured once the dialog has faded in: its contrast is that of the page only at full opacity.
        $this->waitUntil('document.querySelector("#lightbox-festival-1").open && getComputedStyle(document.querySelector("#lightbox-festival-1")).opacity === "1"');

        self::assertSame([], $this->axe('#lightbox-festival-1'));
    }

    /**
     * The thumbnail opens its image in a modal dialog, the browser or the dialog controller running its invokers;
     * Escape closes it and gives the focus back to the thumbnail, and its close button closes it too.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testALightboxOpensAtItsThumbnailAndClosesAtEscapeOrByItsButton(string $page): void
    {
        $this->open($page);
        $this->focus('[commandfor="lightbox-festival-2"]');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector("#lightbox-festival-2").matches(":modal")');
        $this->waitUntil('document.querySelector("#lightbox-festival-2 img").complete');

        self::assertTrue($this->read('(() => { const image = document.querySelector("#lightbox-festival-2 img").getBoundingClientRect(); return image.bottom <= innerHeight && image.right <= innerWidth && image.width > 0; })()'));

        $this->press(WebDriverKeys::ESCAPE);
        $this->waitForFocus('[commandfor="lightbox-festival-2"]');

        $this->click('[commandfor="lightbox-festival-2"]');
        $this->waitUntil('document.querySelector("#lightbox-festival-2").open');
        $this->click('#lightbox-festival-2 .isLightboxClose');
        $this->waitUntil('!document.querySelector("#lightbox-festival-2").open');
    }

    /**
     * A gallery lays its images in columns as wide as its container allows: fewer on a phone, without overflowing it,
     * three at least on a wide screen.
     */
    #[DataProvider('plainAndStrict')]
    public function testAGalleryFitsItsColumnsToItsContainer(string $page): void
    {
        $columns = 'getComputedStyle(document.querySelector("#festival > ul")).gridTemplateColumns.split(" ").length';

        $this->browser()->manage()->window()->setSize(new WebDriverDimension(375, 800));
        $this->open($page);
        $phone = $this->read($columns);
        self::assertIsInt($phone);
        self::assertLessThanOrEqual(2, $phone);
        self::assertSame([], $this->read('[...document.querySelectorAll("#images > *")].filter((part) => part.getBoundingClientRect().right > document.documentElement.clientWidth + 1).map((part) => part.className)'));

        $this->browser()->manage()->window()->setSize(new WebDriverDimension(1280, 800));
        $this->open($page);
        self::assertGreaterThan(max(2, $phone), $this->read($columns));
    }

    /**
     * The variants of a picture follow the reader's system: the dark one where it is dark, the still one where motion
     * is reduced, the fallback otherwise.
     */
    #[DataProvider('plainAndStrict')]
    public function testAPictureFollowsTheColourSchemeAndTheMotionOfTheSystem(string $page): void
    {
        $source = 'document.querySelector("#themed").currentSrc';

        $light = [['name' => 'prefers-color-scheme', 'value' => 'light'], ['name' => 'prefers-reduced-motion', 'value' => 'no-preference']];

        foreach ([[$light, 'teal'], [[['name' => 'prefers-color-scheme', 'value' => 'dark']], 'navy'], [[['name' => 'prefers-reduced-motion', 'value' => 'reduce'], ['name' => 'prefers-color-scheme', 'value' => 'dark']], 'olive']] as [$features, $colour]) {
            $this->emulate($features);
            $this->open($page);
            $this->perform('document.querySelector("#themed").scrollIntoView()');
            $this->waitUntil('document.querySelector("#themed").complete && '.$source);

            $current = $this->read($source);
            self::assertIsString($current);
            self::assertStringContainsString($colour, $current);
        }

        $this->emulate();
    }

    public function testTheDarkThemeRepaintsThePanels(): void
    {
        $this->open('index.html');
        $clear = $this->read('getComputedStyle(document.querySelector("#dialog-modal")).backgroundColor');
        $this->open('dark.html');

        self::assertNotSame($clear, $this->read('getComputedStyle(document.querySelector("#dialog-modal")).backgroundColor'));
    }

    /**
     * What the kit writes and the stylesheet does not dress would show here.
     */
    public function testEveryPartOfThePageIsDressedByTheSheet(): void
    {
        $this->open('index.html');

        // The parts named here are dressed by their element or by their role.
        $this->perform('const rules = (list) => [...list].flatMap((rule) => [rule, ...(rule.cssRules ? rules(rule.cssRules) : [])]); window.dressed = rules([...document.styleSheets].flatMap((sheet) => [...sheet.cssRules])).map((rule) => rule.selectorText ?? "").join(" ")');
        self::assertSame([], $this->read('[...document.querySelectorAll("[data-slot]")].map((part) => part.dataset.slot).filter((slot, index, slots) => slots.indexOf(slot) === index).filter((slot) => !["checkbox", "input", "label", "textarea", "dialog-trigger", "sheet-trigger", "popover-trigger", "dropdown-menu-trigger", "tooltip-trigger", "select", "select-option", "select-optgroup", "alert-dialog-trigger", "accordion-item", "accordion-trigger", "accordion-content", "kbd", "progress", "radio-group-item", "dialog-content", "alert-dialog-content", "collapsible", "separator", "table-caption", "table-header", "table-body", "table-footer", "table-row", "table-head", "table-cell", "switch", "tabs-list"].includes(slot) && !document.querySelector(`[data-slot="${slot}"]`).matches("[class*=is], [class*=has], button") && !window.dressed.includes(`[data-slot="${slot}"]`))'));
    }

    /**
     * axe-core on what 0.4 adds: the picture with its variant for forced colours, its placeholder and its description,
     * the image far down with its preview, and the deferred gallery, with a lightbox open; in clear, in dark and right
     * to left.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testThePlaceholdersPreviewsDescriptionsAndDeferredGalleryPassAxe(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));

        self::assertSame([], $this->axe('#forced'));
        self::assertSame([], $this->axe('#images figure:has(#forced)'));
        self::assertSame([], $this->axe('#far'));

        $this->perform('document.querySelector("[commandfor=\\"lightbox-archive-12\\"]").scrollIntoView()');
        $this->focus('[commandfor="lightbox-archive-12"]');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector("#lightbox-archive-12").open && getComputedStyle(document.querySelector("#lightbox-archive-12")).opacity === "1"');

        self::assertSame([], $this->axe('#lightbox-archive-12'));
    }

    /**
     * A deferred gallery: the browser skips its figures off screen, each kept at the ratio of its image until it is
     * rendered; its cells reach into the gap by the width of the focus ring, which the focus of a thumbnail then shows.
     */
    #[DataProvider('plainAndStrict')]
    public function testADeferredGallerySkipsItsFiguresOffScreenAtTheirRatio(string $page): void
    {
        $this->browser()->manage()->window()->setSize(new WebDriverDimension(1280, 800));
        $this->open($page);

        self::assertSame(
            ['auto', true, true],
            $this->read('(() => { const items = [...document.querySelectorAll("#archive li")], last = items[items.length - 1], previous = items[items.length - 2], ratio = (item) => { const box = item.getBoundingClientRect(), style = getComputedStyle(item); return (box.height - 2 * parseFloat(style.paddingTop)) / (box.width - 2 * parseFloat(style.paddingLeft)); }; return [getComputedStyle(last).contentVisibility, last.getBoundingClientRect().top > innerHeight && Math.abs(ratio(last) - 0.5) < 0.02, previous.getBoundingClientRect().top > innerHeight && Math.abs(ratio(previous) - 1) < 0.02]; })()'),
        );

        $this->perform('document.querySelector("#archive li:last-child").scrollIntoView()');
        $this->focus('[commandfor="lightbox-archive-12"]');

        self::assertTrue($this->read('(() => { const item = document.querySelector("#archive li:last-child"), style = getComputedStyle(item), ring = getComputedStyle(document.querySelector("[commandfor=\\"lightbox-archive-12\\"]")); return parseFloat(style.paddingLeft) >= parseFloat(ring.outlineWidth) + parseFloat(ring.outlineOffset) && document.activeElement.matches(":focus-visible"); })()'));
    }

    /**
     * The preview of an image far down the page is painted behind it through the CSSOM until the image has been
     * fetched: here it fails, and the preview goes all the same.
     */
    #[DataProvider('plainAndStrict')]
    public function testAPreviewIsPaintedUntilTheImageArrives(string $page): void
    {
        $this->open($page);

        self::assertTrue($this->read('getComputedStyle(document.querySelector("#previewed")).backgroundImage.startsWith("url(\"data:image/svg+xml")'));

        $this->perform('document.querySelector("#previewed").scrollIntoView()');
        $this->waitUntil('getComputedStyle(document.querySelector("#previewed")).backgroundImage === "none"');
    }

    /**
     * Where colours are forced, the picture shows its variant drawn for them; its placeholder paints its box otherwise.
     */
    #[DataProvider('plainAndStrict')]
    public function testAPictureShowsItsVariantForForcedColours(string $page): void
    {
        $source = 'document.querySelector("#forced").currentSrc';

        $this->emulate([['name' => 'forced-colors', 'value' => 'active']]);
        $this->open($page);
        $this->perform('document.querySelector("#forced").scrollIntoView()');
        $this->waitUntil('document.querySelector("#forced").complete && '.$source);
        $forced = $this->read($source);
        self::assertIsString($forced);
        self::assertStringContainsString('black', $forced);

        $this->emulate([['name' => 'forced-colors', 'value' => 'none']]);
        $this->open($page);
        $this->perform('document.querySelector("#forced").scrollIntoView()');
        $this->waitUntil('document.querySelector("#forced").complete && '.$source);
        $plain = $this->read($source);
        self::assertIsString($plain);
        self::assertStringContainsString('teal', $plain);
        self::assertNotSame('rgba(0, 0, 0, 0)', $this->read('getComputedStyle(document.querySelector("#forced")).backgroundColor'));

        $this->emulate();
    }

    /**
     * axe-core on what 0.5 adds: the caption over its image, the gallery laid out as a carousel, the image with its points,
     * the hero, the video with its captions and transcript, and the figure of several images; then on the frames, the
     * token and the pixel art; in clear, in dark and right to left, and under the strict policy.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testTheNewImageRecipesPassAxe(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));

        self::assertSame([], $this->axe('#figures'));
        self::assertSame([], $this->axe('#frames'));
    }

    /**
     * The caption lies over the foot of its image, as wide as it, its light text on a dark veil.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testACaptionOverItsImageLiesOnItsFoot(string $page): void
    {
        $this->open($page);
        $this->perform('document.querySelector("#overlaid").scrollIntoView()');

        self::assertSame(
            [true, true, true, 'oklch(0.99 0 0)'],
            $this->read('(() => { const image = document.querySelector("#overlaid").getBoundingClientRect(), caption = document.querySelector("#overlaid").closest("figure").querySelector("figcaption"), box = caption.getBoundingClientRect(); return [Math.abs(box.bottom - image.bottom) < 1, Math.abs(box.left - image.left) < 1 && Math.abs(box.right - image.right) < 1, box.top > image.top, getComputedStyle(caption).color]; })()'),
        );
    }

    /**
     * A gallery laid out as a carousel: one row wider than its box, which snaps, and which the arrows scroll once the list
     * has the focus; the browser draws a marker per figure and names its buttons from the attributes of the list.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testACarouselGalleryIsARowThatSnapsAndScrollsAtTheArrows(string $page): void
    {
        $this->open($page);
        $list = 'document.querySelector("#strip ul")';

        self::assertSame(
            [true, true, 'x mandatory', true],
            $this->read('(() => { const list = '.$list.', items = [...list.children], style = getComputedStyle(list); return [list.scrollWidth > list.clientWidth, items.every((item) => Math.abs(item.getBoundingClientRect().top - items[0].getBoundingClientRect().top) < 1), style.scrollSnapType, style.scrollMarkerGroup.startsWith("after")]; })()'),
        );
        self::assertStringContainsString('Next photo', (string) json_encode($this->read('getComputedStyle('.$list.', "::scroll-button(inline-end)").content')));

        $this->perform($list.'.scrollIntoView()');
        $this->focus('#strip ul');
        $this->press($this->isRightToLeft($page) ? WebDriverKeys::ARROW_LEFT : WebDriverKeys::ARROW_RIGHT);
        $this->waitUntil('Math.abs('.$list.'.scrollLeft) > 0');
    }

    /**
     * Each point stands at its place on the image, the same right to left, the typed attr() placing the one between two
     * classes exactly; on a phone, the points read as a list under the image.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testThePointsOfAnImageStandAtTheirPlace(string $page): void
    {
        $this->open($page);
        $this->perform('document.querySelector("#plan").scrollIntoView()');

        self::assertSame(
            [[20, 30], [72.5, 64]],
            $this->read('(() => { const image = document.querySelector("#plan img").getBoundingClientRect(); return [...document.querySelectorAll("#plan [data-slot=hotspot]")].map((point) => { const box = point.getBoundingClientRect(); return [Math.round(((box.left + box.width / 2) - image.left) / image.width * 200) / 2, Math.round(((box.top + box.height / 2) - image.top) / image.height * 200) / 2]; }); })()'),
        );

        $this->browser()->manage()->window()->setSize(new WebDriverDimension(375, 800));
        $this->open($page);

        self::assertTrue($this->read('(() => { const image = document.querySelector("#plan img").getBoundingClientRect(); return [...document.querySelectorAll("#plan [data-slot=hotspot]")].every((point) => point.getBoundingClientRect().top >= image.bottom && point.getBoundingClientRect().right <= document.documentElement.clientWidth); })()'));

        $this->browser()->manage()->window()->setSize(new WebDriverDimension(1280, 800));
    }

    /**
     * The image of a hero covers its whole box, its content on a veil over it.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testAHeroCoversItsBoxWithItsImage(string $page): void
    {
        $this->open($page);

        self::assertSame(
            [true, true, 'cover'],
            $this->read('(() => { const hero = document.querySelector("#hero").getBoundingClientRect(), image = document.querySelector("#hero img"), box = image.getBoundingClientRect(), content = document.querySelector("#hero .isHeroContent").getBoundingClientRect(); return [Math.abs(box.width - hero.width) < 1 && Math.abs(box.height - hero.height) < 1, content.top >= hero.top && content.bottom <= hero.bottom, getComputedStyle(image).objectFit]; })()'),
        );
    }

    /**
     * The video waits for its reader: nothing fetched, its space reserved at its ratio on a phone, its captions shown;
     * played by the reader, its file arrives.
     */
    #[DataProvider('plainAndStrict')]
    public function testAVideoWaitsForItsReader(string $page): void
    {
        $this->browser()->manage()->window()->setSize(new WebDriverDimension(375, 800));
        $this->open($page);
        $video = 'document.querySelector("#clip")';

        self::assertSame(
            [true, 0, true, 'showing'],
            $this->read('(() => { const video = '.$video.', box = video.getBoundingClientRect(); return [video.paused, video.readyState, Math.abs(box.width / box.height - 16 / 9) < 0.02, video.textTracks[0].mode]; })()'),
        );

        $this->perform($video.'.muted = true; '.$video.'.play()');
        $this->waitUntil($video.'.readyState > 0 && '.$video.'.videoWidth === 320');

        $this->browser()->manage()->window()->setSize(new WebDriverDimension(1280, 800));
    }

    /**
     * Several images under one caption, in as many columns as asked, the caption under them all.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testAFigureLaysItsImagesInColumnsUnderOneCaption(string $page): void
    {
        $this->open($page);

        self::assertSame(
            [3, true, true],
            $this->read('(() => { const images = [...document.querySelectorAll("#moments img")], caption = document.querySelector("#moments").closest("figure").querySelector("figcaption").getBoundingClientRect(); return [getComputedStyle(document.querySelector("#moments")).gridTemplateColumns.split(" ").length, images.every((image) => Math.abs(image.getBoundingClientRect().top - images[0].getBoundingClientRect().top) < 1), images.every((image) => image.getBoundingClientRect().bottom <= caption.top)]; })()'),
        );
    }

    /**
     * A header that grows, as when its links wrap in a narrower window, over the element that has the focus: the page
     * scrolls to show the element, whole, below the header.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testAHeaderThatGrowsOverTheFocusScrollsThePageToShowIt(string $page): void
    {
        $this->open($page);
        $this->perform('const bar = document.querySelector(".isStickyHeader"); bar.remove(); bar.id = "bar"; const field = document.createElement("input"); field.id = "beneath"; field.setAttribute("aria-label", "Beneath"); document.body.prepend(bar, field); field.style.marginBlock = "1500px";');
        $this->waitUntil('document.documentElement.style.getPropertyValue("--phil-sticky-header-size") === document.querySelector("#bar").offsetHeight + "px"');
        $this->perform('const field = document.querySelector("#beneath"); field.focus({preventScroll: true}); scrollBy({top: field.getBoundingClientRect().top - document.querySelector("#bar").getBoundingClientRect().bottom - 4, behavior: "instant"});');

        self::assertTrue($this->read('document.querySelector("#beneath").getBoundingClientRect().top >= document.querySelector("#bar").getBoundingClientRect().bottom'), 'in view before');

        $this->perform('const bar = document.querySelector("#bar"); bar.style.minHeight = bar.offsetHeight + document.querySelector("#beneath").offsetHeight + 40 + "px";');
        $this->waitUntil('document.documentElement.style.getPropertyValue("--phil-sticky-header-size") === document.querySelector("#bar").offsetHeight + "px"');
        $this->waitUntil('document.querySelector("#beneath").getBoundingClientRect().top >= document.querySelector("#bar").getBoundingClientRect().bottom');
        self::assertTrue($this->read('document.querySelector("#beneath").matches(":focus")'));
    }

    /**
     * The button of the demonstration plays the celebration: its canvas comes over the whole page, hidden from screen
     * readers and letting the pointer through, the message is said, and the canvas goes. What is drawn on it is the
     * matter of the tests of the controller.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testACelebrationSaysItsMessageDrawsOverThePageAndGoes(string $page): void
    {
        $this->open($page);

        self::assertSame(['status', 'polite', '', false], $this->read('(() => { const region = document.querySelector("#victory .isCelebrationMessage"); return [region.getAttribute("role"), region.getAttribute("aria-live"), region.textContent, Boolean(document.querySelector("#victory canvas"))]; })()'));

        $this->perform(self::WATCH);
        $this->focus('#celebrate');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('window.canvas');

        self::assertSame(['true', 'none', 'fixed', true, true], $this->read('window.canvas'));
        $this->waitUntil('document.querySelector("#victory .isCelebrationMessage").textContent === "You won!"');
        $this->waitUntilTheCelebrationGoes();
    }

    /**
     * Any element of the page plays the celebration by the DOM event `celebrate`, its `detail` giving the message and
     * the effect of this time.
     */
    #[DataProvider('plainAndStrict')]
    public function testTheEventCelebratePlaysTheCelebrationWithItsOwnMessage(string $page): void
    {
        $this->open($page);
        $this->perform(self::WATCH);
        $this->perform('document.querySelector("#own").dispatchEvent(new CustomEvent("celebrate", {bubbles: true, detail: {message: "Bingo", effect: "fireworks"}}))');

        $this->waitUntil('window.drawn > 0');
        $this->waitUntil('document.querySelector("#victory .isCelebrationMessage").textContent === "Bingo"');
        $this->waitUntilTheCelebrationGoes();
    }

    /**
     * With its sounds turned on by its button, the celebration sounds, draws and says its message, whether its action
     * plays it or the podium and the scratch card ask for it by the event `celebrate`. The buttons are pressed from the
     * keyboard, which an image loaded late does not move away.
     */
    #[DataProvider('plainAndStrict')]
    public function testACelebrationPlaysWithItsSoundsOnFromEachRecipeThatAsksForIt(string $page): void
    {
        $this->open($page);

        try {
            $this->perform('window.sounded = 0; const start = AudioScheduledSourceNode.prototype.start; AudioScheduledSourceNode.prototype.start = function (...values) { window.sounded++; return start.apply(this, values); }; '.self::WATCH);
            $this->perform('document.querySelector("#podium").dataset.podiumEffectValue = "confetti"; document.querySelector("#scratch").dataset.scratchCardEffectValue = "confetti";');
            $this->focus('#victory .isCelebrationSound');
            $this->press(WebDriverKeys::ENTER);
            $this->waitUntil('document.querySelector("#victory .isCelebrationSound").getAttribute("aria-pressed") === "true"');

            foreach (['#celebrate', '#rise', '#scratch button'] as $button) {
                $this->perform('window.sounded = 0; window.drawn = 0; document.querySelector("#victory .isCelebrationMessage").textContent = "";');
                $this->focus($button);
                $this->press(WebDriverKeys::ENTER);
                $this->waitUntil('window.drawn > 0');
                $this->waitUntil('document.querySelector("#victory .isCelebrationMessage").textContent === "You won!"');
                $this->waitUntilTheCelebrationGoes();

                self::assertGreaterThan(0, $this->read('window.sounded'), $button);
            }
        } finally {
            $this->perform('localStorage.clear()');
        }
    }

    /**
     * Where motion is reduced, by the system or by `data-motion="reduce"` on the root, the message is said and no canvas
     * ever comes.
     */
    #[DataProvider('plainAndStrict')]
    public function testNothingIsDrawnUnderReducedMotionButTheMessageIsSaid(string $page): void
    {
        $this->emulate([['name' => 'prefers-reduced-motion', 'value' => 'reduce']]);

        try {
            $this->open($page);
            $this->perform(self::WATCH);
            $this->focus('#celebrate');
            $this->press(WebDriverKeys::ENTER);
            $this->waitUntil('document.querySelector("#victory .isCelebrationMessage").textContent === "You won!"');
            usleep(300_000);

            self::assertSame(0, $this->read('window.drawn'));
        } finally {
            $this->emulate();
        }

        $this->open($page);
        $this->perform('document.documentElement.dataset.motion = "reduce"; '.self::WATCH);
        $this->perform('window.dispatchEvent(new CustomEvent("celebrate"))');
        $this->waitUntil('document.querySelector("#victory .isCelebrationMessage").textContent === "You won!"');
        usleep(300_000);

        self::assertSame(0, $this->read('window.drawn'));
    }

    /**
     * Under reduced motion, every effect says its message and draws nothing, as the default one does.
     */
    #[DataProvider('plainAndStrict')]
    public function testEveryEffectSaysItsMessageAndDrawsNothingUnderReducedMotion(string $page): void
    {
        $this->emulate([['name' => 'prefers-reduced-motion', 'value' => 'reduce']]);

        try {
            $this->open($page);
            $this->perform(self::WATCH);

            $this->perform('document.body.insertAdjacentHTML("beforeend", "<ul id=\\"wave-row\\"><li>One</li><li>Two</li></ul>")');

            foreach (CelebrationStream::EFFECTS as $effect) {
                $this->perform(\sprintf('window.dispatchEvent(new CustomEvent("celebrate", {detail: {message: "Won with %1$s", effect: "%1$s", focus: "#wave-row"}}))', $effect));
                $this->waitUntil(\sprintf('document.querySelector("#victory .isCelebrationMessage").textContent === "Won with %s"', $effect));
            }

            usleep(300_000);

            self::assertSame(0, $this->read('window.drawn'));
            self::assertSame(0, $this->read('document.getAnimations().filter((animation) => animation.effect?.target?.closest?.("#wave-row")).length'), 'nothing lifted');
        } finally {
            $this->emulate();
        }
    }

    /**
     * The effects drawn on a canvas since the wave: the canvas of each comes over the page, and goes; without images of the site,
     * the shapes fall as confetti and the mascot is a little figure.
     */
    #[DataProvider('plainAndStrict')]
    public function testTheRocketTheRainbowTheDrumRollTheApplauseTheReactionsTheShapesAndTheMascotDrawAndGo(string $page): void
    {
        $this->open($page);
        $this->perform(self::WATCH);

        foreach (['rocket', 'rainbow', 'drum-roll', 'applause', 'reactions', 'shapes', 'mascot'] as $effect) {
            $this->perform(\sprintf('window.drawn = 0; window.dispatchEvent(new CustomEvent("celebrate", {detail: {message: "Won with %1$s", effect: "%1$s", reaction: "👏"}}))', $effect));
            $this->waitUntil('window.drawn > 0');
            $this->waitUntil(\sprintf('document.querySelector("#victory .isCelebrationMessage").textContent === "Won with %s"', $effect));
            $this->waitUntilTheCelebrationGoes();
        }
    }

    /**
     * The wave lifts the children of its focus one after the other, by animations added to their transforms, draws
     * nothing, and sets them down.
     */
    #[DataProvider('plainAndStrict')]
    public function testTheWaveLiftsTheChildrenOfItsFocusAndDrawsNothing(string $page): void
    {
        $this->open($page);
        $this->perform('document.body.insertAdjacentHTML("beforeend", "<ul id=\\"wave-row\\"><li>One</li><li>Two</li><li>Three</li></ul>"); '.self::WATCH);

        self::assertSame(
            [3, 'add', [0, 120, 240]],
            $this->read('(() => { window.dispatchEvent(new CustomEvent("celebrate", {detail: {message: "The wave", effect: "wave", focus: "#wave-row"}})); const animations = document.getAnimations().filter((animation) => animation.effect?.target?.closest?.("#wave-row")); return [animations.length, animations[0]?.effect.composite, animations.map((animation) => animation.effect.getTiming().delay)]; })()'),
        );
        $this->waitUntil('document.querySelector("#victory .isCelebrationMessage").textContent === "The wave"');
        $this->waitUntil('0 === document.getAnimations().filter((animation) => animation.effect?.target?.closest?.("#wave-row")).length');

        self::assertSame(0, $this->read('window.drawn'));
    }

    /**
     * A celebration on a page that arrives on a victory plays as soon as it connects; removed from the page, it stops at
     * once and leaves the page free for the next one.
     */
    #[DataProvider('plainAndStrict')]
    public function testACelebrationPlaysAtOnceWithAutoplayAndStopsWhenRemoved(string $page): void
    {
        $arrive = 'const copy = document.querySelector("#celebrations > .isCelebration").cloneNode(true); copy.id = "%s"; copy.querySelector("button")?.remove(); copy.querySelector("canvas")?.remove(); copy.querySelector(".isCelebrationMessage").textContent = ""; copy.dataset.celebrationAutoplayValue = "true"; copy.dataset.celebrationMessageValue = "First place"; copy.dataset.celebrationDurationValue = "4000"; document.querySelector("#celebrations").replaceChildren(copy);';

        $this->open($page);
        // Each canvas that comes into a celebration, with how many the celebrations then hold.
        $this->perform('window.arrived = []; new MutationObserver((records) => records.forEach((record) => record.addedNodes.forEach((node) => { if ("CANVAS" === node.nodeName) { window.arrived.push([node.parentElement?.id, document.querySelectorAll("#celebrations canvas").length]); } }))).observe(document.querySelector("#celebrations"), {childList: true, subtree: true});');
        $this->perform(\sprintf($arrive, 'arrival'));
        $this->waitUntil('window.arrived.length > 0');
        $this->waitUntil('document.querySelector("#arrival .isCelebrationMessage").textContent === "First place"');

        $this->perform(\sprintf($arrive, 'next'));
        $this->waitUntil('window.arrived.length > 1');

        self::assertSame([['arrival', 1], ['next', 1]], $this->read('window.arrived'));
    }

    /**
     * axe-core on the celebration, waiting and while it plays, in clear, in dark and right to left.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testACelebrationPassesAxe(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));

        self::assertSame([], $this->axe('#celebrations'));

        $this->perform(self::HOLD);
        $this->focus('#celebrate');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector("#victory canvas") && document.querySelector("#victory .isCelebrationMessage").textContent !== ""');

        self::assertSame([], $this->axe('#celebrations'));
    }

    /**
     * The frame, the token, the pixel art and the name of a view transition come from the sheet alone: the corners, the
     * line and the shadow of the tokens, a square disc in its ring, pixels kept square, and a name under which a view
     * transition moves the image.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testAFrameATokenPixelArtAndATransitionComeFromTheSheet(string $page): void
    {
        $this->open($page);
        $this->perform('document.querySelector("#frames").scrollIntoView()');

        self::assertSame(
            [true, 'solid', true, '50%', true, 'cover', '4px', 'pixelated', 'poster'],
            $this->read('(() => { const framed = getComputedStyle(document.querySelector("#framed")), pawn = document.querySelector("#pawn"), token = getComputedStyle(pawn), box = pawn.getBoundingClientRect(); return [framed.borderTopLeftRadius !== "0px", framed.borderTopStyle, framed.boxShadow !== "none", token.borderTopLeftRadius, Math.abs(box.width - box.height) < 1, token.objectFit, token.borderTopWidth, getComputedStyle(document.querySelector("#pixels")).imageRendering, getComputedStyle(document.querySelector("#poster")).viewTransitionName]; })()'),
        );

        $this->browser()->manage()->timeouts()->setScriptTimeout(10);
        self::assertTrue($this->browser()->executeAsyncScript('const done = arguments[arguments.length - 1]; const transition = document.startViewTransition(() => document.querySelector("#poster").classList.add("isMoved")); transition.ready.then(() => done(document.documentElement.getAnimations({subtree: true}).some((animation) => animation.effect.pseudoElement === "::view-transition-group(poster)")), (error) => done(String(error)));'));
    }

    /**
     * On paper: the carousel a grid printed whole, without markers or buttons; a figure never cut, its caption kept
     * with its image and its veil printed; an image never taller than the page; a deferred gallery rendered whole; the
     * close button of a lightbox and the canvas of a celebration left out.
     */
    #[DataProvider('plainAndStrict')]
    public function testTheImagesPrintLegibly(string $page): void
    {
        $this->open($page);
        $this->perform(self::HOLD);
        $this->focus('#celebrate');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector("#victory canvas")');
        $this->emulate([], 'print');

        try {
            self::assertSame(
                ['row', true, 'none', 'avoid', 'avoid', 'exact', true, 'visible', 'none', 'none', 'avoid'],
                $this->read('(() => { const strip = document.querySelector("#strip ul"), style = getComputedStyle(strip), figure = document.querySelector("#overlaid").closest("figure"), caption = figure.querySelector("figcaption"); return [style.gridAutoFlow, strip.scrollWidth <= strip.clientWidth + 1, style.scrollMarkerGroup, getComputedStyle(figure).breakInside, getComputedStyle(caption).breakBefore, getComputedStyle(caption).printColorAdjust, getComputedStyle(document.querySelector("#photo")).maxHeight.endsWith("px"), getComputedStyle(document.querySelector("#archive li")).contentVisibility, getComputedStyle(document.querySelector("#lightbox-festival-1 .isLightboxClose")).display, getComputedStyle(document.querySelector("#victory canvas")).display, getComputedStyle(document.querySelector("#festival li")).breakInside]; })()'),
            );
        } finally {
            $this->emulate();
        }
    }

    /**
     * Right to left: a caption reads from the right, a gallery and a carousel start on the right, the button at the
     * start of a carousel points to the right, and the close button of a lightbox sits in the top left corner; the
     * mirror left to right.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testTheImagesReadInTheDirectionOfThePage(string $page): void
    {
        $rtl = $this->isRightToLeft($page);
        $this->open($page);

        self::assertSame(
            [$rtl, $rtl, $rtl, $rtl, !$rtl],
            $this->read('(() => { const caption = document.querySelector("#photo").closest("figure").querySelector("figcaption"), range = document.createRange(); range.selectNodeContents(caption.firstChild); const text = range.getBoundingClientRect(), box = caption.getBoundingClientRect(), gallery = [...document.querySelectorAll("#festival li")].map((item) => item.getBoundingClientRect()), strip = document.querySelector("#strip ul"), first = strip.firstElementChild.getBoundingClientRect(), list = strip.getBoundingClientRect(), start = getComputedStyle(strip, "::scroll-button(inline-start)").content; return [Math.abs(text.right - box.right) < Math.abs(text.left - box.left), gallery[0].left > gallery[1].left, Math.abs(first.right - list.right) < Math.abs(first.left - list.left), start.includes("\u203A"), start.includes("\u2039")]; })()'),
        );

        $this->focus('[commandfor="lightbox-festival-1"]');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector("#lightbox-festival-1").open');

        self::assertSame($rtl, $this->read('(() => { const close = document.querySelector("#lightbox-festival-1 .isLightboxClose").getBoundingClientRect(), dialog = document.querySelector("#lightbox-festival-1").getBoundingClientRect(); return close.left + close.width / 2 < dialog.left + dialog.width / 2; })()'));
    }

    /**
     * An aspect ratio and a badge of a colour of its own, without a style attribute: a common ratio by its class, any
     * other by the typed attr() of its data attributes, the colour of the badge by that of its data-color; in clear and
     * under the strict policy alike.
     */
    #[DataProvider('plainAndStrict')]
    public function testARatioAndTheColourOfABadgeHoldWithoutAStyleAttribute(string $page): void
    {
        $this->open($page);

        self::assertSame(
            [false, 160, 90, 160, 64, '102,51,153,255', '102,51,153,255'],
            $this->read('(() => { const wide = document.querySelector("#wide-ratio").getBoundingClientRect(), odd = document.querySelector("#odd-ratio").getBoundingClientRect(), badge = getComputedStyle(document.querySelector("#purple-badge")), painted = (colour) => { const context = document.createElement("canvas").getContext("2d"); context.fillStyle = colour; context.fillRect(0, 0, 1, 1); return context.getImageData(0, 0, 1, 1).data.join(); }; return [["#wide-ratio", "#odd-ratio", "#purple-badge"].some((selector) => document.querySelector(selector).hasAttribute("style")), Math.round(wide.width), Math.round(wide.height), Math.round(odd.width), Math.round(odd.height), painted(badge.color), painted(badge.borderTopColor)]; })()'),
        );
    }

    /**
     * Every recipe of the page renders under the strict policy with nothing refused, and the policy holds: a style
     * attribute written afterwards is refused, and seen.
     */
    #[DataProvider('strictModes')]
    public function testThePageRendersUnderAStrictPolicyThatRefusesWhatItForbids(string $page): void
    {
        $this->open($page);

        self::assertSame([], $this->read('window.violations'));

        $this->perform('document.body.insertAdjacentHTML("beforeend", "<b id=\\"probe\\" style=\\"color: rgb(255, 0, 0)\\">Refused</b>")');
        $this->waitUntil('window.violations.length === 1 && window.violations[0].startsWith("style-src-attr inline")');

        self::assertNotSame('rgb(255, 0, 0)', $this->read('getComputedStyle(document.querySelector("#probe")).color'));

        $this->perform('window.violations = []');
    }

    /**
     * An `article` is a card by its element, but for the one that holds the title of the page; a Card stays one whatever
     * its title.
     */
    #[DataProvider('modes')]
    public function testAnArticleIsACardUnlessItIsThePage(string $page): void
    {
        $this->open($page);
        $this->perform('window.frame = (selector) => { const style = getComputedStyle(document.querySelector(selector)); return [style.borderTopStyle, style.paddingTop, style.boxShadow !== "none"]; }');

        self::assertSame(['solid', '16px', true], $this->read('frame("#bare-article")'));
        self::assertSame('0px', $this->read('getComputedStyle(document.querySelector("#bare-article > :last-child")).marginBottom'));
        self::assertSame(['none', '0px', false], $this->read('frame("#page-article")'));
        self::assertSame(['solid', '0px', true], $this->read('frame("#titled-card")'), 'a Card spaces its parts itself');
    }

    /**
     * A region that is loading turns a ring and still answers, for a form of filters says it while its answer comes; the
     * page, which Turbo marks at each visit, draws none, and a dialog or a popover stays in its place.
     */
    #[DataProvider('modes')]
    public function testABusyRegionShowsARingAndStaysUsable(string $page): void
    {
        $this->open($page);
        $this->perform('window.ring = (selector) => getComputedStyle(document.querySelector(selector), "::after").animationName; document.querySelector("#busy-region-button").addEventListener("click", () => { window.answered = true; }); ["html", "body", "#busy-region", "#dialog-modal"].forEach((selector) => document.querySelector(selector).setAttribute("aria-busy", "true")); document.body.insertAdjacentHTML("beforeend", "<div id=busy-popover popover aria-busy=true>Loading</div>")');

        self::assertSame(['none', 'none', 'phil-spin'], $this->read('["html", "body", "#busy-region"].map(ring)'));

        $this->click('#busy-region-button');
        self::assertTrue($this->read('window.answered === true'));

        $this->perform('document.querySelector("#dialog-modal").showModal(); document.querySelector("#busy-popover").showPopover()');
        self::assertSame(['fixed', 'fixed', 'phil-spin'], $this->read('[getComputedStyle(document.querySelector("#dialog-modal")).position, getComputedStyle(document.querySelector("#busy-popover")).position, ring("#busy-popover")]'));
    }

    /**
     * What an image asks for holds in a box that has a say on its images: whole in an AspectRatio and in a BeforeAfter, a
     * disc in a text; and an image that asks for nothing covers the box, or is rounded by the text.
     */
    #[DataProvider('plainAndStrict')]
    public function testAnImageKeepsItsFitAndItsFrameInTheBoxesOfOthers(string $page): void
    {
        $this->open($page);
        $this->perform('window.look = (selector, property) => getComputedStyle(document.querySelector(selector))[property]');

        self::assertSame(['contain', 'cover', 'contain', 'contain'], $this->read('["#contained-ratio img", "#covered-ratio img", "#contained-cut [data-slot=before-after-after] img", "#contained-cut [data-slot=before-after-before] img"].map((selector) => look(selector, "objectFit"))'));
        self::assertSame(['50%', true], $this->read('[look("#prose-token", "borderTopLeftRadius"), look("#prose-plain", "borderTopLeftRadius") !== "0px"]'));

        $this->emulate([], 'print');

        try {
            self::assertSame(['contain', 'contain', 'cover', 'cover'], $this->read('["#contained-ratio img", "#covered-ratio img", "#pawn", ".isBleed img"].map((selector) => look(selector, "objectFit"))'), 'on paper, whole unless it covers its box by itself');
        } finally {
            $this->emulate();
        }
    }

    /**
     * A group of buttons is a row by its role; the recipes that carry the role for something else keep their layout, and
     * the buttons of a ButtonGroup stay soldered.
     */
    #[DataProvider('modes')]
    public function testAGroupOfControlsIsARowAndTheRecipesKeepTheirs(string $page): void
    {
        $this->open($page);
        $this->perform('document.querySelector("#carousel [data-slot=carousel-item]").append(document.createElement("button")); document.body.insertAdjacentHTML("beforeend", "<div id=menu-group data-slot=dropdown-menu-group role=group><button></button></div>"); window.look = (selector, property) => getComputedStyle(document.querySelector(selector))[property]');

        self::assertSame(['flex', '8px'], $this->read('[look("#bare-group", "display"), look("#bare-group", "columnGap")]'));
        self::assertSame(['tabular-nums'], $this->read('[look("#bare-output", "fontVariantNumeric")]'));
        self::assertSame(['block', 'block', '0px'], $this->read('[look("#carousel [data-slot=carousel-item]", "display"), look("#menu-group", "display"), look("#soldered", "columnGap")]'));
        self::assertTrue($this->read('(() => { const [first, second] = [...document.querySelectorAll("#soldered > button")].map((button) => button.getBoundingClientRect()); return Math.abs(Math.max(first.left, second.left) - Math.min(first.right, second.right)) <= 1.5; })()'), 'the buttons share their border');
    }

    /**
     * That a panel stands on a side of its trigger, within `room` pixels of it and never over it, and, when `edge` is
     * given, that this edge of both is the same.
     */
    private function assertStandsBy(string $panel, string $trigger, string $side, ?string $edge = null, int $room = 8): void
    {
        $gap = ['top' => 't.top - p.bottom', 'bottom' => 'p.top - t.bottom', 'left' => 't.left - p.right', 'right' => 'p.left - t.right'][$side] ?? self::fail($side);

        $this->waitUntil(\sprintf(
            '(() => { const p = document.querySelector(%s).getBoundingClientRect(), t = document.querySelector(%s).getBoundingClientRect(), gap = %s; return gap > 0 && Math.abs(gap - %d) < 7 && %s; })()',
            json_encode($panel, \JSON_THROW_ON_ERROR),
            json_encode($trigger, \JSON_THROW_ON_ERROR),
            $gap,
            $room,
            null === $edge ? 'true' : \sprintf('Math.abs(p.%1$s - t.%1$s) < 1', $edge),
        ));
    }

    /**
     * The sides of a tooltip where its arrow is seen, a pixel out of the bubble and level with the middle of its trigger.
     */
    private function arrows(string $wrapper = '#hint_wrapper', string $trigger = '#hint_trigger'): mixed
    {
        return $this->read(\sprintf(
            '(() => { const w = document.querySelector(%s), b = w.getBoundingClientRect(), t = document.querySelector(%s).getBoundingClientRect(), x = t.left + t.width / 2, y = t.top + t.height / 2; return Object.entries({top: [x, b.top - 2], bottom: [x, b.bottom + 2], left: [b.left - 2, y], right: [b.right + 2, y]}).filter(([, point]) => w.contains(document.elementFromPoint(...point))).map(([side]) => side); })()',
            json_encode($wrapper, \JSON_THROW_ON_ERROR),
            json_encode($trigger, \JSON_THROW_ON_ERROR),
        ));
    }

    /**
     * The violations axe-core finds in a part of the page, each rule with the parts it found it in, once the transitions
     * of that part have ended, two seconds at most: a colour read halfway through its transition is neither the one
     * before nor the one after.
     *
     * @param list<string> $rules those to run alone; none runs all those of WCAG 2.2 A and AA
     *
     * @return list<string>
     */
    private function axe(string $selector, array $rules = []): array
    {
        $this->browser()->manage()->timeouts()->setScriptTimeout(30);
        $violations = $this->browser()->executeAsyncScript(\sprintf(
            'const done = arguments[arguments.length - 1], root = document.querySelector(%s); Promise.race([Promise.all(root.getAnimations({subtree: true}).filter((animation) => "running" === animation.playState && Number.isFinite(animation.effect?.getComputedTiming().endTime)).map((animation) => animation.finished.catch(() => null))), new Promise((resolve) => setTimeout(resolve, 2000))]).then(() => axe.run(root, {runOnly: %s}).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error])));',
            json_encode($selector, \JSON_THROW_ON_ERROR),
            json_encode([] === $rules ? ['type' => 'tag', 'values' => ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']] : ['type' => 'rule', 'values' => $rules], \JSON_THROW_ON_ERROR),
        ));
        self::assertIsArray($violations);

        return array_values(array_filter($violations, is_string(...)));
    }

    private function disabledInTheAccessibilityTree(string $selector): bool
    {
        $element = $this->command('Runtime.evaluate', ['expression' => \sprintf('document.querySelector(%s)', json_encode($selector, \JSON_THROW_ON_ERROR))])['result'] ?? null;
        self::assertIsArray($element);
        $nodes = $this->command('Accessibility.getPartialAXTree', ['objectId' => $element['objectId'] ?? null, 'fetchRelatives' => false])['nodes'] ?? null;
        self::assertIsArray($nodes);
        self::assertIsArray($nodes[0] ?? null);
        self::assertIsArray($nodes[0]['properties'] ?? null);

        return array_any($nodes[0]['properties'], static fn (mixed $property): bool => \is_array($property) && 'disabled' === ($property['name'] ?? null) && ['type' => 'boolean', 'value' => true] === ($property['value'] ?? null));
    }

    /**
     * A scroll-driven fade in, on a page scrolled to its top, has ended; a view transition runs its animations in at
     * most 0.01ms.
     */
    private function assertMotionStops(bool $open = true): void
    {
        if ($open) {
            $this->open('index.html');
        }

        $this->perform('scrollTo(0, 0); const style = document.createElement("style"); style.textContent = "@keyframes reveal { from { opacity: 0 } to { opacity: 1 } } #revealed { animation: reveal linear both; animation-timeline: scroll(root); }"; document.head.append(style); const revealed = document.createElement("p"); revealed.id = "revealed"; revealed.textContent = "Revealed"; document.body.append(revealed);');
        $this->waitUntil('getComputedStyle(document.querySelector("#revealed")).opacity === "1"');

        $this->perform('window.transitionDurations = null; const transition = document.startViewTransition(() => document.querySelector("#revealed").textContent = "Changed"); transition.ready.then(() => { window.transitionDurations = document.documentElement.getAnimations({subtree: true}).filter((animation) => animation.effect.pseudoElement?.startsWith("::view-transition")).map((animation) => animation.effect.getTiming().duration); });');
        $this->waitUntil('Array.isArray(window.transitionDurations)');

        $durations = $this->read('window.transitionDurations');
        self::assertIsArray($durations);
        self::assertNotSame([], $durations);

        foreach ($durations as $duration) {
            self::assertIsNumeric($duration);
            self::assertLessThanOrEqual(0.01, (float) $duration);
        }
    }

    /**
     * Forces the pseudo-classes of a state on every control and every row of the page.
     *
     * @param list<string> $states
     */
    private function force(array $states): void
    {
        $this->command('DOM.enable');
        $this->command('CSS.enable');
        $document = $this->command('DOM.getDocument', ['depth' => 0]);
        self::assertIsArray($document['root'] ?? null);
        $found = $this->command('DOM.querySelectorAll', ['nodeId' => $document['root']['nodeId'], 'selector' => 'main :is(a, button, input, select, textarea, summary, label, tr, li, [data-slot=tree-row])']);
        self::assertIsArray($found['nodeIds'] ?? null);

        foreach ($found['nodeIds'] as $id) {
            $this->command('CSS.forcePseudoState', ['nodeId' => $id, 'forcedPseudoClasses' => $states]);
        }
    }

    /**
     * The podium waits below its steps, rises by its button, pressed by the keyboard, then stands and says its winner; the first stands in the
     * middle on the screen and first in the list.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testAPodiumRisesByItsButtonThenSaysItsWinner(string $page): void
    {
        $this->open($page);

        self::assertSame(['waiting', ''], $this->read('[document.querySelector("#podium").dataset.state, document.querySelector("#podium [data-slot=podium-message]").textContent]'));
        self::assertSame(['Ada', 'Grace', 'Alan'], $this->read('[...document.querySelectorAll("#podium [data-slot=podium-name]")].map((name) => name.textContent)'));

        // By the keyboard: the deferred images above it may still move the button while a pointer reaches for it.
        $this->focus('#rise');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector("#podium").dataset.state === "risen"');

        self::assertSame('Ada wins', $this->read('document.querySelector("#podium [data-slot=podium-message]").textContent'));
        self::assertTrue($this->read('(() => { const [first, second, third] = [1, 2, 3].map((place) => document.querySelector(`#podium [data-place="${place}"]`).getBoundingClientRect()); return document.dir === "rtl" ? third.left < first.left && first.left < second.left : second.left < first.left && first.left < third.left; })()'));
        self::assertTrue($this->read('(() => { const steps = [1, 2, 3].map((place) => document.querySelector(`#podium [data-place="${place}"] [data-slot=podium-step]`).getBoundingClientRect().height); return steps[0] > steps[1] && steps[1] > steps[2]; })()'));
    }

    /**
     * Where motion is reduced, the places stand from the start, and its button says the winner at once.
     */
    public function testAPodiumStandsAtOnceWhereMotionIsReduced(): void
    {
        $this->emulate([['name' => 'prefers-reduced-motion', 'value' => 'reduce']]);

        try {
            $this->open('index.html');

            self::assertSame('risen', $this->read('document.querySelector("#podium").dataset.state'));
            $this->focus('#rise');
            $this->press(WebDriverKeys::ENTER);
            self::assertSame('Ada wins', $this->read('document.querySelector("#podium [data-slot=podium-message]").textContent'));
        } finally {
            $this->emulate();
        }
    }

    /**
     * The scratch card covers its prize, hidden from screen readers and the keyboard; scratched by a pointer past its
     * threshold, the prize is revealed, said, and the cover fades away.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testAScratchCardIsScratchedAwayByAPointer(string $page): void
    {
        $this->open($page);
        $this->waitUntil('document.querySelector("#scratch canvas")');

        self::assertSame(['true', true, false, 'true'], $this->read('(() => { const prize = document.querySelector("#scratch [data-slot=scratch-card-prize]"); return [prize.getAttribute("aria-hidden"), prize.inert, document.querySelector("#scratch [data-slot=scratch-card-button]").hidden, document.querySelector("#scratch canvas").getAttribute("aria-hidden")]; })()'));

        $this->perform('(() => { const canvas = document.querySelector("#scratch canvas"), box = canvas.getBoundingClientRect(), at = (type, x, y) => canvas.dispatchEvent(new PointerEvent(type, {bubbles: true, pointerId: 1, clientX: box.left + x * box.width, clientY: box.top + y * box.height})); at("pointerdown", 0.05, 0.2); for (let step = 0; step <= 40; step++) { at("pointermove", step / 40, 0.2 + 0.6 * ((step % 4) / 3)); } at("pointerup", 1, 0.5); })()');
        $this->waitUntil('document.querySelector("#scratch [data-slot=scratch-card-message]").textContent === "A free coffee"');

        self::assertSame([null, false, true], $this->read('(() => { const prize = document.querySelector("#scratch [data-slot=scratch-card-prize]"); return [prize.getAttribute("aria-hidden"), prize.inert, document.querySelector("#scratch [data-slot=scratch-card-button]").hidden]; })()'));
        $this->waitUntil('!document.querySelector("#scratch canvas")');
    }

    /**
     * Its button reveals the prize at once by the keyboard, and gives the prize the focus.
     */
    #[DataProvider('modes')]
    public function testAScratchCardIsRevealedByTheKeyboard(string $page): void
    {
        $this->open($page);
        $this->waitUntil('!document.querySelector("#scratch [data-slot=scratch-card-button]").hidden');
        $this->focus('#scratch [data-slot=scratch-card-button]');
        $this->press(WebDriverKeys::ENTER);

        $this->waitForFocus('#scratch [data-slot=scratch-card-prize]');
        self::assertSame('A free coffee', $this->read('document.querySelector("#scratch [data-slot=scratch-card-message]").textContent'));
    }

    /**
     * The seasonal decor draws over the page without taking a click, hides its eggs in the nests of the page, counts
     * them as they are found by the keyboard, plays the celebration of the page on its secret code, and stays closed once closed.
     */
    #[DataProvider('modes')]
    #[DataProvider('strictModes')]
    public function testASeasonalDecorDrawsHidesItsEggsHearsItsCodeAndStaysClosed(string $page): void
    {
        $this->open($page);
        $put = 'localStorage.removeItem("phil-seasonal-decor:closed:test-holiday"); localStorage.removeItem("phil-seasonal-decor:eggs:test-holiday"); document.querySelector("#festive").append(document.querySelector("#decor").content.cloneNode(true));';
        $this->perform($put);
        $this->waitUntil('document.querySelector("#festive [data-slot=seasonal-decor] canvas")');

        self::assertSame(['true', 'none', 'fixed', false, 2], $this->read('(() => { const canvas = document.querySelector("#festive [data-slot=seasonal-decor] canvas"), style = getComputedStyle(canvas); return [canvas.getAttribute("aria-hidden"), style.pointerEvents, style.position, document.querySelector("#festive [data-slot=seasonal-decor-close]").hidden, document.querySelectorAll("#nest [data-slot=seasonal-decor-egg]").length]; })()'));

        $this->focus('#nest [data-slot=seasonal-decor-egg]');
        $this->press(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector("#festive [data-slot=seasonal-decor-counter]").textContent === "Eggs found: 1 of 2"');
        self::assertSame('1', $this->read('localStorage.getItem("phil-seasonal-decor:eggs:test-holiday")'));

        $this->perform('document.activeElement?.blur()');
        $this->press('g', 'o');
        $this->waitUntil('document.querySelector("#victory .isCelebrationMessage").textContent === "Secret found"');

        $this->click('#festive [data-slot=seasonal-decor-close]');
        self::assertSame([true, '1', 0], $this->read('[document.querySelector("#festive [data-slot=seasonal-decor]").hidden, localStorage.getItem("phil-seasonal-decor:closed:test-holiday"), document.querySelectorAll("#nest [data-slot=seasonal-decor-egg]").length]'));

        $this->perform('document.querySelector("#festive [data-slot=seasonal-decor]").remove(); document.querySelector("#festive").append(document.querySelector("#decor").content.cloneNode(true));');
        $this->waitUntil('document.querySelector("#festive [data-slot=seasonal-decor]").hidden');
        self::assertFalse($this->read('Boolean(document.querySelector("#festive [data-slot=seasonal-decor] canvas"))'));
        $this->perform('localStorage.removeItem("phil-seasonal-decor:closed:test-holiday"); localStorage.removeItem("phil-seasonal-decor:eggs:test-holiday");');
    }

    /**
     * Where motion is reduced, the decor is a still picture: its canvas stays, drawn once.
     */
    public function testASeasonalDecorIsAStillPictureWhereMotionIsReduced(): void
    {
        $this->emulate([['name' => 'prefers-reduced-motion', 'value' => 'reduce']]);

        try {
            $this->open('index.html');
            $this->perform('localStorage.removeItem("phil-seasonal-decor:closed:test-holiday"); document.querySelector("#festive").append(document.querySelector("#decor").content.cloneNode(true));');
            $this->waitUntil('document.querySelector("#festive [data-slot=seasonal-decor] canvas")');
            $this->perform('window.decorStarted = performance.now()');
            $this->waitUntil('performance.now() - window.decorStarted > 2500');

            self::assertTrue($this->read('Boolean(document.querySelector("#festive [data-slot=seasonal-decor] canvas"))'), 'still there after its run');
        } finally {
            $this->emulate();
        }
    }

    /**
     * A frame counts for 64 ms at most: a celebration on a loaded machine, which draws few of them, lasts longer than
     * its duration, and than what `waitUntil()` waits for.
     */
    private function waitUntilTheCelebrationGoes(): void
    {
        $this->browser()->wait(60)->until(fn (): bool => true === $this->read('!document.querySelector("#victory canvas")'));
    }
}
