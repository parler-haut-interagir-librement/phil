<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Browser;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverElement;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBuilderUi\Infrastructure\Doctrine\DoctrineOutlineRepository;
use Phil\MenuBuilderUi\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The editor in a headless Chrome, under a strict Content Security Policy: without a script, then with the buttons, the
 * arrow keys and the pointer, when the browser suite of the PHIL UX kit installed Stimulus and axe-core (`npm ci` in the
 * kit's tests/Browser).
 *
 * It needs a chromedriver that drives the installed Chrome; it is skipped, with the reason, when the session cannot
 * start.
 */
#[CoversNothing]
final class EditorBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9628;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9629;

    private const string PAGE = '/admin/menus/main';

    private static ?WebServerManager $server = null;

    private ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        $public = __DIR__.'/public';
        self::$server = new WebServerManager($public, self::HOST, self::PORT, $public.'/index.php');
        self::$server->start();
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        self::$server?->quit();
        self::$server = null;
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->browser?->quit();
        $this->browser = null;
    }

    public function testWithoutAScriptEveryButtonWorksAndKeepsTheFocus(): void
    {
        $this->openEditor(cookie: 'noscript');
        self::assertFalse($this->find('[data-part="handle"]')->isDisplayed());

        $this->press('button[value="in:c"]');
        self::assertSame('a0 b1 c1 d2 e0', $this->fields());
        self::assertSame('in:c', $this->script('return document.activeElement.value;'));
        self::assertSame('“C” moved: 2 of 2 under “A”, level 2.', $this->announced());

        $this->press('button[value="remove:b"]');
        self::assertSame('a0 c1 d2 e0', $this->fields());
        self::assertSame('OL', $this->script('return document.activeElement.tagName;'));

        $this->find('#phil-menu-new-label')->sendKeys('Group');
        $this->press('button[value="add"]');
        self::assertSame('Group', $this->script('return document.activeElement.value;'));

        $this->press('button[value="save"]');
        self::assertStringEndsWith('?done=saved', $this->browser()->getCurrentURL());
        $this->assertSound();
    }

    public function testTheEnterKeyInALabelShowsThePreviewAndSavesNothing(): void
    {
        $this->openEditor(cookie: 'noscript');
        $this->mark();
        $this->find('#phil-menu-a-label')->sendKeys(['1', WebDriverKeys::ENTER]);
        $this->waitForAnotherPage();

        self::assertSame('The preview is up to date.', $this->announced());
        self::assertStringNotContainsString('done', $this->browser()->getCurrentURL());
    }

    public function testTheButtonsMoveInThePageAndSayWhere(): void
    {
        $this->openEditor();
        $this->find('button[value="in:c"]')->click();

        self::assertSame('a0 b1 c1 d2 e0', $this->fields());
        self::assertSame('“C” moved: 2 of 2 under “A”, level 2.', $this->announced());
        self::assertSame('2 of 2 under “A”, level 2', $this->find('[data-key="c"] [data-part="place"]')->getText());
        self::assertSame('in:c', $this->script('return document.activeElement.value;'));
        self::assertSame('true', $this->find('button[value="down:c"]')->getAttribute('aria-disabled'));
        self::assertTrue($this->find('[data-phil--menu-builder-ui--editor-target="stale"]')->isDisplayed());

        $this->find('button[value="down:c"]')->click();
        $this->waitForStatus('“C” is already the last at its level.');
        $this->script('window.said = 0; new MutationObserver(() => ++window.said).observe(document.querySelector("[role=status]"), {childList: true, characterData: true, subtree: true});');
        $this->find('button[value="down:c"]')->click();
        $this->browser()->wait(5)->until(fn (): bool => 0 < $this->script('return window.said;'), 'The same sentence is said again.');

        $this->find('button[value="remove:a"]')->click();
        self::assertSame('b0 c0 d1 e0', $this->fields());
        self::assertSame('handle b', $this->focus());
        $this->waitForStatus('“A” was removed. What was under it went up one level.');
    }

    public function testTheArrowKeysMoveFromTheHandle(): void
    {
        $this->openEditor();
        $handle = $this->find('[data-key="e"] [data-part="handle"]');

        foreach ([[WebDriverKeys::ARROW_UP, 'a0 b1 e0 c0 d1'], [WebDriverKeys::ARROW_RIGHT, 'a0 b1 e1 c0 d1'], [WebDriverKeys::ARROW_LEFT, 'a0 b1 e0 c0 d1'], [WebDriverKeys::ARROW_DOWN, 'a0 b1 c0 d1 e0']] as [$key, $expected]) {
            $handle->sendKeys($key);
            self::assertSame($expected, $this->fields());
            self::assertSame('handle e', $this->focus());
        }

        $handle->sendKeys([WebDriverKeys::CONTROL, WebDriverKeys::ARROW_UP]);
        self::assertSame('a0 b1 c0 d1 e0', $this->fields());
    }

    public function testWrittenFromRightToLeftTheArrowsAndTheDragTurnToo(): void
    {
        $this->openEditor(cookie: 'rtl');
        $this->find('[data-key="e"] [data-part="handle"]')->sendKeys(WebDriverKeys::ARROW_LEFT);
        self::assertSame('a0 b1 c0 d1 e1', $this->fields());

        $this->drag('e', -34, 0);
        $this->drop();
        self::assertSame('a0 b1 c0 d1 e2', $this->fields());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function pointers(): iterable
    {
        yield 'a mouse' => [false];
        yield 'a finger' => [true];
    }

    #[DataProvider('pointers')]
    public function testAnEntryIsDraggedWithWhatItHolds(bool $isTouch): void
    {
        $this->openEditor();
        $this->drag('c', 0, -2000, $isTouch);
        self::assertSame(['c', 'd'], $this->script('return [...document.querySelectorAll(".phil-menu-dragged")].map((entry) => entry.dataset.key);'));
        $this->drop($isTouch);

        self::assertSame('c0 d1 a0 b1 e0', $this->fields());
        self::assertSame('“C” moved: 1 of 3, level 1.', $this->announced());
        self::assertSame('handle c', $this->focus());
        self::assertSame(0, $this->script('return document.querySelectorAll(".phil-menu-dragged").length;'));

        $this->drag('e', 70, 0, $isTouch);
        $this->drop($isTouch);
        self::assertSame('c0 d1 a0 b1 e2', $this->fields());
    }

    public function testTheEscapeKeyPutsTheDraggedEntryBack(): void
    {
        $this->openEditor();
        $this->drag('c', 0, -2000);
        self::assertSame('c0 d1 a0 b1 e0', $this->fields());

        $this->browser()->getKeyboard()->sendKeys(WebDriverKeys::ESCAPE);
        self::assertSame('a0 b1 c0 d1 e0', $this->fields());
        $this->waitForStatus('“C” is back in its place.');
        self::assertSame('handle c', $this->focus());
        $this->drop();
        self::assertSame('a0 b1 c0 d1 e0', $this->fields());
    }

    public function testATrembleIsNotADrag(): void
    {
        $this->openEditor();
        $this->drag('c', 3, 3);
        $this->drop();

        self::assertSame('a0 b1 c0 d1 e0', $this->fields());
        self::assertSame('', $this->announced());
        self::assertSame('false', $this->find('[data-controller]')->getAttribute('data-phil--menu-builder-ui--editor-changed-value'));
    }

    public function testTheNamesFollowTheLabel(): void
    {
        $this->openEditor();
        $this->find('#phil-menu-a-label')->clear();
        $this->find('#phil-menu-a-label')->sendKeys('Start');

        self::assertSame('Start', $this->find('#phil-menu-a-name')->getText());
        self::assertStringContainsString('under “Start”', $this->find('[data-key="b"] [data-part="place"]')->getText());
        self::assertSame('Up Start', $this->script('return document.querySelector("button[value=\'up:a\']").textContent.trim();'));
    }

    public function testLeavingWithoutSavingIsAsked(): void
    {
        // WebDriver answers the question of the browser by itself: the event is sent by hand.
        $isAsked = 'const event = new Event("beforeunload", {cancelable: true}); window.dispatchEvent(event); return event.defaultPrevented;';
        $this->openEditor();
        self::assertFalse($this->script($isAsked));
        $this->find('button[value="in:c"]')->click();
        self::assertTrue($this->script($isAsked));
        $this->script('document.querySelector("form").addEventListener("submit", () => sessionStorage.setItem("asked", (() => { '.$isAsked.' })()));');

        $this->press('button[value="save"]');
        self::assertStringEndsWith('?done=saved', $this->browser()->getCurrentURL());
        self::assertSame('false', $this->script('return sessionStorage.getItem("asked");'));
        self::assertSame('a0 b1 c1 d2 e0', $this->fields());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function screens(): iterable
    {
        yield 'narrow, in English' => ['en', 320];
        yield 'narrow, in French' => ['fr', 320];
        yield 'wide, in English' => ['en', 1000];
    }

    #[DataProvider('screens')]
    public function testThePagesAreSound(string $language, int $width): void
    {
        $this->openEditor($language, width: $width);
        self::assertSame($language, $this->script('return document.documentElement.lang;'));
        $this->script('document.querySelector("details").open = true;');
        $this->assertSound();

        $this->find('#phil-menu-a-label')->clear();
        $this->press('button[value="save"]');
        self::assertCount(1, $this->browser()->findElements(WebDriverBy::cssSelector('[role="alert"]')));
        $this->assertSound();

        $this->browser()->request('GET', '/admin/menus/');
        $this->assertSound();
    }

    public function testTwoHundredEntriesStayQuick(): void
    {
        $this->openEditor(entries: array_map(static fn (int $number): OutlineEntry => OutlineEntry::of('e'.$number, ['en' => 'Entry '.$number], 'home', $number % 3 > 0 ? 1 : 0), range(3, 202)));
        $time = $this->script('const button = document.querySelector("button[value=\'down:e3\']"); const start = performance.now(); for (let press = 0; press < 5; ++press) { button.click(); } return (performance.now() - start) / 5;');

        self::assertIsNumeric($time);
        self::assertLessThan(500, $time, 'Milliseconds for a move.');
    }

    /**
     * The menu `a0 b1 c0 d1 e0` or the entries given, saved, and its editor opened.
     *
     * @param list<OutlineEntry>|null $entries
     */
    private function openEditor(string $language = 'en', ?string $cookie = null, int $width = 1000, ?array $entries = null): void
    {
        $kernel = new TestKernel('browser', true);
        $kernel->boot();

        $entityManager = $kernel->getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        $entries ??= [$this->entry('a', 0), $this->entry('b', 1), $this->entry('c', 0), $this->entry('d', 1), $this->entry('e', 0)];
        new DoctrineOutlineRepository($entityManager)->write('main', MenuOutline::of(...$entries), 0, new DateTimeImmutable());
        $kernel->shutdown();
        restore_exception_handler();

        $this->browser($language)->manage()->window()->setSize(new WebDriverDimension($width, 900));
        $this->browser()->request('GET', self::PAGE);

        if (null !== $cookie) {
            $this->script('document.cookie = arguments[0] + "=1; path=/";', [$cookie]);
            $this->browser()->request('GET', self::PAGE);
        }

        if ('noscript' === $cookie) {
            return;
        }

        if (!is_file(\dirname(__DIR__, 3).'/ux-kit-bundle/tests/Browser/node_modules/@hotwired/stimulus/dist/stimulus.js')) {
            self::markTestSkipped("No Stimulus: the kit's browser suite is not installed next to this package.");
        }

        $this->browser()->waitForVisibility('[data-part="handle"]');
    }

    private function entry(string $key, int $depth): OutlineEntry
    {
        return OutlineEntry::of($key, ['en' => strtoupper($key), 'fr' => strtoupper($key)], 'home', $depth);
    }

    /**
     * Presses a button that sends the form, and waits for the page that answers.
     */
    private function press(string $selector): void
    {
        $this->mark();
        $this->find($selector)->click();
        $this->waitForAnotherPage();
    }

    private function mark(): void
    {
        $this->script('window.before = true;');
    }

    private function waitForAnotherPage(): void
    {
        $this->browser()->wait(10)->until(fn (): bool => true === $this->script('return undefined === window.before && "complete" === document.readyState;'));
    }

    /**
     * Holds the handle of an entry and moves it, in steps, as a hand does. By the protocol of Chrome: WebDriver loses the
     * capture of the pointer between two of its commands.
     */
    private function drag(string $key, int $across, int $down, bool $isTouch = false): void
    {
        $this->script('document.documentElement.style.zoom = "0.5"; document.querySelector("ol").scrollIntoView();');
        $box = $this->script('const box = arguments[0].getBoundingClientRect(); return [Math.round(box.left + box.width / 2), Math.round(box.top + box.height / 2)];', [$this->find('[data-key="'.$key.'"] [data-part="handle"]')]);
        self::assertIsArray($box);
        self::assertIsInt($box[0]);
        self::assertIsInt($box[1]);
        $down = max($down, 2 - $box[1]);
        $this->point($isTouch ? 'touchStart' : 'mousePressed', $box[0], $box[1]);

        foreach ([1, 2, 3, 4] as $step) {
            $this->point($isTouch ? 'touchMove' : 'mouseMoved', $box[0] + intdiv($across * $step, 4), $box[1] + intdiv($down * $step, 4));
        }
    }

    private function drop(bool $isTouch = false): void
    {
        $this->point($isTouch ? 'touchEnd' : 'mouseReleased', 0, 0);
    }

    private function point(string $type, int $x, int $y): void
    {
        $driver = $this->browser()->getWebDriver();
        self::assertInstanceOf(RemoteWebDriver::class, $driver);
        $tools = new ChromeDevToolsDriver($driver);

        if (str_starts_with($type, 'touch')) {
            $tools->execute('Input.dispatchTouchEvent', ['type' => $type, 'touchPoints' => 'touchEnd' === $type ? [] : [['x' => $x, 'y' => $y]]]);

            return;
        }

        $tools->execute('Input.dispatchMouseEvent', ['type' => $type, 'x' => $x, 'y' => $y, 'button' => 'left', 'buttons' => 'mouseReleased' === $type ? 0 : 1, 'clickCount' => 1]);
    }

    /**
     * What the form would send: each key with its depth.
     */
    private function fields(): string
    {
        $fields = $this->script('return [...new FormData(document.querySelector("form"))].filter(([name]) => name.endsWith("[depth]")).map(([name, depth]) => name.slice(8, name.indexOf("]")) + depth).join(" ");');
        self::assertIsString($fields);

        return $fields;
    }

    private function focus(): string
    {
        $focus = $this->script('return document.activeElement.dataset.part + " " + document.activeElement.closest("[data-key]")?.dataset.key;');
        self::assertIsString($focus);

        return $focus;
    }

    private function announced(): string
    {
        return $this->find('[role="status"]')->getText();
    }

    private function waitForStatus(string $status): void
    {
        $this->browser()->wait(5)->until(fn (): bool => $status === $this->announced(), 'The status is "'.$this->announced().'".');
        self::assertSame($status, $this->announced());
    }

    private function find(string $selector): WebDriverElement
    {
        return $this->browser()->findElement(WebDriverBy::cssSelector($selector));
    }

    /**
     * @param list<mixed> $arguments
     */
    private function script(string $script, array $arguments = []): mixed
    {
        return $this->browser()->executeScript($script, $arguments);
    }

    private function browser(string $language = 'en'): Client
    {
        if ($this->browser instanceof Client) {
            return $this->browser;
        }

        $options = new ChromeOptions();
        $options->addArguments(['--headless=new', '--window-size=1000,900', '--disable-gpu', '--no-sandbox']);
        $options->setExperimentalOption('prefs', ['intl.accept_languages' => $language]);

        try {
            $this->browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], 'http://'.self::HOST.':'.self::PORT);
        } catch (Throwable $throwable) {
            $this->browser = null;
            self::markTestSkipped('No Chrome session starts: '.strtok($throwable->getMessage(), "\n"));
        }

        return $this->browser;
    }

    /**
     * The page fits the screen, and axe-core finds nothing in it.
     */
    private function assertSound(): void
    {
        $widths = $this->script('return [document.documentElement.scrollWidth, window.innerWidth];');
        self::assertIsArray($widths);
        self::assertLessThanOrEqual($widths[1], $widths[0], 'The page scrolls sideways.');
        $axe = \dirname(__DIR__, 3).'/ux-kit-bundle/tests/Browser/node_modules/axe-core/axe.min.js';

        if (!is_file($axe)) {
            return;
        }

        $this->script((string) file_get_contents($axe));
        $this->browser()->manage()->timeouts()->setScriptTimeout(30);
        $violations = $this->browser()->executeAsyncScript('const done = arguments[arguments.length - 1]; axe.run(document, {runOnly: {type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]}}).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error]));');
        self::assertSame([], $violations);
    }
}
