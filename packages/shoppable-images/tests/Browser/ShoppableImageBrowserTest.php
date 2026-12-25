<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Browser;

use Facebook\WebDriver\Interactions\WebDriverActions;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\Remote\RemoteWebElement;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;

/**
 * Both controllers in a real Chrome, in an application installed as doc/installation.md says and served under a
 * Content-Security-Policy without `unsafe-inline`: the hotspots on the image and their cards beside them, in a window
 * that scrolls and shrinks, the editor by mouse, finger and keyboard, both without JavaScript, and axe-core on each.
 * What a screen reader says is not checked here.
 *
 * It needs the chromedriver of the system on the PATH, and Stimulus and axe-core, installed by
 * `npm ci --ignore-scripts` in this directory; it is skipped without them. Run apart: `composer test:browser`.
 */
#[CoversNothing]
final class ShoppableImageBrowserTest extends TestCase
{
    private const string HOST = '127.0.0.1';

    private const int PORT = 9199;

    /** The port of chromedriver, away from its default and from the other suites'. */
    private const int DRIVER_PORT = 9626;

    private const int SECONDS = 10;

    private const string HELPERS = <<<'JS_WRAP'
        const q = (selector) => document.querySelector(selector);
        const all = (selector) => [...document.querySelectorAll(selector)];
        const centre = (element) => { const r = element.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; };
        const inPercents = (element, image) => { const r = image.getBoundingClientRect(); const [x, y] = centre(element); return [Math.round((x - r.left) / r.width * 100), Math.round((y - r.top) / r.height * 100)]; };
        const beside = (point, card) => {
            const p = point.getBoundingClientRect(); const c = card.getBoundingClientRect();
            const inside = c.left >= 7.5 && c.top >= 7.5 && c.right <= document.documentElement.clientWidth - 7.5 && c.bottom <= innerHeight - 7.5;
            const near = Math.abs(c.top - p.bottom - 8) < 1 || Math.abs(p.top - c.bottom - 8) < 1;
            const across = c.left <= p.right && c.right >= p.left;
            return inside && near && across ? 'beside' : JSON.stringify({ point: p, card: c });
        };
        const field = (row, name) => all('.shoppable-editor__rows > li')[row].querySelector(`[data-field="${name}"]`);
        const rows = () => all('.shoppable-editor__rows > li').map((row) => ['sku', 'left', 'top'].map((name) => row.querySelector(`[data-field="${name}"]`).value));
        const markers = () => all('.shoppable-editor__marker').map((marker) => marker.textContent);
    
        JS_WRAP;

    private static ?WebServerManager $server = null;

    private static ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        if (!is_file(__DIR__.'/node_modules/axe-core/axe.min.js') || !is_file(__DIR__.'/node_modules/@hotwired/stimulus/dist/stimulus.js')) {
            self::markTestSkipped('Stimulus and axe-core are missing: run `npm ci --ignore-scripts` in '.__DIR__.'.');
        }

        $public = __DIR__.'/public';
        self::$server = new WebServerManager($public, self::HOST, self::PORT, $public.'/index.php', '', ['TMPDIR' => sys_get_temp_dir()]);
        self::$server->start();

        // The first request builds the container and the templates: the tests then wait for the browser only.
        file_get_contents('http://'.self::HOST.':'.self::PORT.'/');

        self::$browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT], 'http://'.self::HOST.':'.self::PORT);
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        self::$browser?->quit();
        self::$browser = null;
        self::$server?->quit();
        self::$server = null;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->cdp('Emulation.setScriptExecutionDisabled', ['value' => false]);
        $this->window(1000, 800);
    }

    public function testTheHotspotsArePlacedUnderAStrictContentSecurityPolicy(): void
    {
        $this->openImage();

        self::assertSame([[25, 50], [100, 0], [0, 100]], $this->read('all(".shoppable-image__hotspot").map((point) => inPercents(point, q("figure img")))'));
        self::assertSame([], $this->violations());
        self::assertSame('rgb(0, 0, 0)', $this->read('getComputedStyle(q(".shoppable-image__hotspot")).borderTopColor'), 'the style sheet is imported with the controller');
    }

    public function testAnImageIsNotMirroredInAPageWrittenFromRightToLeft(): void
    {
        $this->openImage('/?dir=rtl');

        self::assertSame([[25, 50], [100, 0], [0, 100]], $this->read('all(".shoppable-image__hotspot").map((point) => inPercents(point, q("figure img")))'));
        $this->element('[popovertarget="salon-1"]')->click();
        $this->assertBeside(1);
    }

    public function testEachCardOpensBesideItsHotspotEvenFromOneToTheNext(): void
    {
        $this->openImage();

        foreach ([1, 2, 3, 1] as $number) {
            $this->element('[popovertarget="salon-'.$number.'"]')->click();
            $this->assertBeside($number);
            self::assertSame(['salon-'.$number], $this->read('all(":popover-open").map((card) => card.id)'));
        }
    }

    public function testACardIsInPlaceInTheFirstFrameThatShowsIt(): void
    {
        $this->openImage();

        self::assertSame('beside', $this->async('q("[popovertarget=salon-1]").click(); requestAnimationFrame(() => done(beside(q("[popovertarget=salon-1]"), q("#salon-1"))));'));
    }

    #[TestWith(['/', 'window.scrollBy(0, 60)'])]
    #[TestWith(['/?in=scroller', 'q(".scroller").scrollTop = 60'])]
    public function testACardFollowsItsHotspotAsThePageOrItsContainerScrolls(string $path, string $scroll): void
    {
        $this->openImage($path);
        $this->element('[popovertarget="salon-1"]')->click();
        $this->assertBeside(1);
        $before = $this->read('q("#salon-1").getBoundingClientRect().top');

        $this->read('('.$scroll.')');

        $this->waitUntil('q("#salon-1").getBoundingClientRect().top !== '.json_encode($before, \JSON_THROW_ON_ERROR));
        $this->assertBeside(1);
    }

    public function testACardKeepsItsWidthInAWindowMadeNarrower(): void
    {
        $this->openImage();
        $this->element('[popovertarget="salon-2"]')->click();
        $this->assertBeside(2);
        $width = $this->read('q("#salon-2").offsetWidth');

        $this->window(400, 800);
        $this->waitUntil('beside(q("[popovertarget=salon-2]"), q("#salon-2")) === "beside"');
        self::assertSame($width, $this->read('q("#salon-2").offsetWidth'), 'open while the window changes');

        $this->window(1000, 800);
        $this->waitUntil('q("#salon-2").getBoundingClientRect().left > 400');
        $this->key(WebDriverKeys::ESCAPE);
        $this->window(400, 800);
        $this->element('[popovertarget="salon-2"]')->click();
        $this->assertBeside(2);
        self::assertSame($width, $this->read('q("#salon-2").offsetWidth'), 'closed while the window changes');
    }

    public function testACardTallerThanTheWindowScrollsToItsButton(): void
    {
        $this->window(160, 70);
        $this->openImage();
        $this->read('q("[popovertarget=salon-1]").click()');
        $this->waitUntil('q("#salon-1").style.top === "8px"');

        self::assertSame([true, true, true], $this->read('(() => { const card = q("#salon-1"); const r = card.getBoundingClientRect(); return [card.scrollHeight > card.clientHeight, r.bottom <= innerHeight, r.right <= document.documentElement.clientWidth]; })()'));
        $this->read('q("#salon-1-add").scrollIntoView({ block: "nearest" })');
        self::assertTrue($this->read('(() => { const [x, y] = centre(q("#salon-1-add")); return document.elementFromPoint(x, y) === q("#salon-1-add"); })()'));
    }

    public function testTheKeyboardOpensACardGoesInItAndClosesIt(): void
    {
        $this->openImage();
        $this->read('q("[popovertarget=salon-1]").focus()');

        $this->key(WebDriverKeys::ENTER);
        $this->assertBeside(1);
        $this->key(WebDriverKeys::TAB);
        self::assertSame('salon-1-name', $this->read('document.activeElement.id'));
        $this->key(WebDriverKeys::ESCAPE);

        self::assertSame([0, 'salon-1'], $this->read('[all(":popover-open").length, document.activeElement.getAttribute("popovertarget")]'));
    }

    public function testTheFormOfACardAddsItsProductToTheCart(): void
    {
        $this->openImage();
        $this->element('[popovertarget="salon-1"]')->click();
        $this->assertBeside(1);
        $this->element('#salon-1-add')->click();

        self::assertSame(['sku' => 'LAMP', 'quantity' => '1'], $this->answer('/cart'));
    }

    public function testWithoutJavaScriptTheNamesShowAndTheCardsOpen(): void
    {
        $this->cdp('Emulation.setScriptExecutionDisabled', ['value' => true]);
        $this->browser()->request('GET', '/');

        self::assertSame([null, ['Brass lamp', 'Velvet sofa', 'Wool rug']], $this->read('[q("figure").dataset.placed ?? null, all(".shoppable-image__hotspot").map((point) => point.innerText)]'));
        self::assertTrue($this->read('all(".shoppable-image__label").every((label) => label.offsetWidth > 20)'));
        $this->element('[popovertarget="salon-1"]')->click();
        self::assertSame(['salon-1'], $this->read('all(":popover-open").map((card) => card.id)'));
        $this->element('#salon-1-add')->click();

        self::assertSame(['sku' => 'LAMP', 'quantity' => '1'], $this->answer('/cart'));
    }

    public function testTheImageAndAnOpenCardPassAxe(): void
    {
        $this->openImage();
        self::assertSame([], $this->axe());
        $this->element('[popovertarget="salon-1"]')->click();
        $this->assertBeside(1);
        self::assertSame([], $this->axe());
    }

    public function testAClickOnTheImageFillsTheFirstRowWithoutAPosition(): void
    {
        $this->openEditor();
        self::assertSame([['1', '2'], []], [$this->read('markers()'), $this->violations()]);
        self::assertSame([[25, 50], [25, 50]], $this->read('all(".shoppable-editor__marker").map((marker) => inPercents(marker, q(".shoppable-editor__frame img")))'));

        $this->clickImage(75, 25);
        self::assertSame([['1', '2', '3'], true, 'Hotspot 3 added.'], $this->read('[markers(), document.activeElement === field(2, "sku"), q(".shoppable-editor__status").textContent]'));
        self::assertSame([75, 25], $this->read('inPercents(all(".shoppable-editor__marker")[2], q(".shoppable-editor__frame img"))'));
    }

    public function testASkuTypedBeforeItsPlaceIsChosenTakesTheClick(): void
    {
        $this->openEditor();
        $this->element('[name="hotspots[3][sku]"]')->sendKeys('SOFA');

        $this->clickImage(75, 25);
        self::assertSame(['SOFA', true, true], $this->read('[rows()[3][0], Math.abs(rows()[3][1] - 75) < 1, Math.abs(rows()[3][2] - 25) < 1]'));
        self::assertSame(['', '', ''], $this->read('rows()[2]'));

        $this->read('field(4, "sku").value = "RUG"');
        $this->element('.shoppable-editor__add')->click();
        self::assertSame([['', '50', '50'], ['RUG', '', '']], $this->read('[rows()[2], rows()[4]]'), 'the button adds a hotspot of its own');
    }

    public function testAMarkerIsDraggedByTheMouseThenMovedByTheArrows(): void
    {
        $this->openEditor();

        $this->dragMarker(1, [[1, 1]]);
        self::assertSame(['LAMP', '25', '50'], $this->read('rows()[1]'), 'a hand that shakes moves nothing');
        self::assertTrue($this->read('document.activeElement === field(1, "sku")'));

        $this->showEditedImage();
        $this->dragMarker(1, [[60, 0], [120, 40]]);
        self::assertSame([true, true], $this->read('[Math.abs(rows()[1][1] - 25 - 12000 / q("img").offsetWidth) < 1, Math.abs(rows()[1][2] - 50 - 4000 / q("img").offsetHeight) < 1]'));
        self::assertSame('2', $this->read('document.activeElement.textContent'), 'the marker keeps the focus for the arrows');

        $this->read('(field(1, "left").value = "12.5", field(1, "top").value = "40")');
        $this->key(WebDriverKeys::ARROW_RIGHT);
        self::assertSame([['LAMP', '13.5', '40'], '13.5 %, 40 %', '2'], $this->read('[rows()[1], q(".shoppable-editor__status").textContent, document.activeElement.textContent]'));
        new WebDriverActions($this->driver())->keyDown(null, WebDriverKeys::SHIFT)->sendKeys(null, WebDriverKeys::ARROW_UP)->keyUp(null, WebDriverKeys::SHIFT)->perform();
        self::assertSame(['LAMP', '13.5', '39.9'], $this->read('rows()[1]'));

        $this->key(WebDriverKeys::ENTER);
        self::assertTrue($this->read('document.activeElement === field(1, "sku")'), 'Enter goes to the fields of the marker');
    }

    public function testAFingerDragsAMarkerAndACancelledTouchPutsItBack(): void
    {
        $this->openEditor();
        [$x, $y] = $this->numbers('centre(all(".shoppable-editor__marker")[1])');

        $this->touch('touchStart', $x, $y);
        $this->touch('touchMove', $x + 50, $y);
        $this->touch('touchMove', $x + 100, $y);
        self::assertNotSame('25', $this->read('rows()[1][1]'));
        $this->touch('touchCancel');
        self::assertSame(['LAMP', '25', '50'], $this->read('rows()[1]'));

        $this->touch('touchStart', $x, $y);
        $this->touch('touchMove', $x + 50, $y);
        $this->touch('touchMove', $x + 100, $y);
        $this->touch('touchEnd');
        self::assertTrue($this->read('Math.abs(rows()[1][1] - 25 - 10000 / q("img").offsetWidth) < 1'));
        self::assertSame(0, $this->read('window.scrollY'), 'the page does not scroll under the finger');
    }

    public function testTheReadingOrderChangesWithTheFocusKeptAndTheMarkersInOrder(): void
    {
        $this->openEditor();
        $this->clickImage(75, 25);
        $this->read('field(2, "sku").value = "SOFA"');

        $this->read('all(".shoppable-editor__rows > li")[2].querySelector("button").focus()');
        $this->key(WebDriverKeys::ENTER);
        self::assertSame([['LAMP', 'SOFA', 'LAMP'], 'Move earlier', 'Moved: it is now hotspot 2.'], $this->read('[rows().slice(0, 3).map((row) => row[0]), document.activeElement.textContent, q(".shoppable-editor__status").textContent]'));
        $this->key(WebDriverKeys::ENTER);
        self::assertSame(['SOFA', 'LAMP', 'LAMP'], $this->read('rows().slice(0, 3).map((row) => row[0])'));

        self::assertSame(['1', '2', '3'], $this->read('markers()'));
        self::assertSame([75, 25], $this->read('inPercents(all(".shoppable-editor__marker")[0], q(".shoppable-editor__frame img"))'));
        self::assertSame(['Hotspot 1, SOFA', 'Hotspot 2, LAMP'], $this->read('all(".shoppable-editor__marker").slice(0, 2).map((marker) => marker.getAttribute("aria-label"))'));
    }

    public function testAnImageTakesNoFiftyFirstHotspotUntilOneIsRemoved(): void
    {
        $this->openEditor('/editor?hotspots=50');

        $this->read('q(".shoppable-editor__add").click()');
        self::assertSame([50, 'An image has at most 50 hotspots: remove some.'], $this->read('[rows().length, q(".shoppable-editor__status").textContent]'));

        $this->read('(field(0, "remove").click(), q(".shoppable-editor__add").click())');
        $this->waitUntil('all(".shoppable-editor__rows > li")[50].querySelector("button").hidden === false');
        self::assertSame([51, 50, 'hotspots[50][sku]'], $this->read('[rows().length, markers().length, document.activeElement.name]'));
    }

    public function testARowToRemoveIsSentWhateverItsNumbers(): void
    {
        $this->openEditor();
        $this->read('(field(0, "left").value = "200", field(0, "remove").click())');
        self::assertSame([['2'], true], $this->read('[markers(), field(0, "left").disabled]'));
        $this->read('field(0, "remove").click()');
        self::assertFalse($this->read('field(0, "left").disabled'));
        $this->read('field(0, "remove").click()');
        $this->element('#save')->click();

        self::assertSame([['LAMP', '25%', '50%']], $this->answer('/editor'));
    }

    public function testAPageBroughtBackFromACacheHasEachMarkerOnce(): void
    {
        $this->openEditor();

        $this->read('(() => { const page = q("main").cloneNode(true); q("main").replaceWith(page); })()');
        $this->waitUntil('markers().length === 2 && q(".shoppable-editor__marker").style.getPropertyValue("--x") === "25%"');
        $this->clickImage(75, 25);

        self::assertSame(['1', '2', '3'], $this->read('markers()'));
    }

    public function testTheHotspotsArePlacedByTheKeyboardAlone(): void
    {
        $this->openEditor('/editor?hotspots=0');
        $this->read('q(".shoppable-editor__add").focus()');
        $this->key(WebDriverKeys::ENTER);
        $this->browser()->switchTo()->activeElement()->sendKeys('SOFA');
        $this->read('q(".shoppable-editor__marker").focus()');
        $this->key(WebDriverKeys::ARROW_LEFT);
        $this->key(WebDriverKeys::ARROW_DOWN);
        $this->read('q("#save").focus()');
        $this->key(WebDriverKeys::ENTER);

        self::assertSame([['SOFA', '49%', '51%']], $this->answer('/editor'));
    }

    public function testWithoutJavaScriptTheEditorIsAFormOfPlainFields(): void
    {
        $this->cdp('Emulation.setScriptExecutionDisabled', ['value' => true]);
        $this->browser()->request('GET', '/editor');

        self::assertSame([true, true, 5], $this->read('[q(".shoppable-editor__hint").hidden, all(".shoppable-editor button").every((button) => button.hidden), rows().length]'));
        $this->element('[name="hotspots[1][remove]"]')->click();
        $this->element('[name="hotspots[4][sku]"]')->sendKeys('SOFA');
        $this->element('[name="hotspots[4][left]"]')->sendKeys('12.5');
        $this->element('[name="hotspots[4][top]"]')->sendKeys('.5');
        $this->element('#save')->click();

        self::assertSame([['LAMP', '25%', '50%'], ['SOFA', '12.5%', '0.5%']], $this->answer('/editor'));
    }

    public function testTheEditorPassesAxeEvenWithFieldsToCorrect(): void
    {
        $this->openEditor();
        self::assertSame([], $this->axe());

        $this->read('(field(0, "sku").value = "", q("#save").click())');
        $this->waitUntil('q("[aria-invalid]") !== null && markers().length === 2');
        self::assertSame('Enter the SKU of a product, at most 64 characters.', $this->read('q("#" + q("[aria-invalid]").getAttribute("aria-describedby")).textContent'));
        self::assertSame([], $this->axe());
    }

    private function openImage(string $path = '/'): void
    {
        $this->browser()->request('GET', $path);
        $this->waitUntil('"placed" in q("figure").dataset && getComputedStyle(q(".shoppable-image__hotspot")).position === "absolute"');
    }

    private function openEditor(string $path = '/editor'): void
    {
        $this->browser()->request('GET', $path);
        $this->waitUntil('!q(".shoppable-editor__hint").hidden && getComputedStyle(q(".shoppable-editor__frame")).position === "relative" && q("img").complete');
    }

    private function assertBeside(int $number): void
    {
        $this->waitUntil('q("#salon-'.$number.'").matches(":popover-open")');
        self::assertSame('beside', $this->async('requestAnimationFrame(() => requestAnimationFrame(() => done(beside(q("[popovertarget=salon-'.$number.']"), q("#salon-'.$number.'")))));'));
    }

    private function clickImage(int $left, int $top): void
    {
        // The focus given to the fields of a row may have scrolled the image away.
        $this->showEditedImage();
        [$x, $y] = $this->numbers('(() => { const r = q(".shoppable-editor__frame img").getBoundingClientRect(); return [r.left + r.width * '.$left.' / 100, r.top + r.height * '.$top.' / 100]; })()');
        foreach (['mousePressed', 'mouseReleased'] as $type) {
            $this->cdp('Input.dispatchMouseEvent', ['type' => $type, 'x' => $x, 'y' => $y, 'button' => 'left', 'clickCount' => 1]);
        }
    }

    private function showEditedImage(): void
    {
        $this->read('q(".shoppable-editor__frame").scrollIntoView()');
    }

    private function touch(string $type, float $x = 0, float $y = 0): void
    {
        $this->cdp('Input.dispatchTouchEvent', ['type' => $type, 'touchPoints' => \in_array($type, ['touchStart', 'touchMove'], true) ? [['x' => $x, 'y' => $y]] : []]);
    }

    /**
     * Drags a marker by these offsets, in one sequence of actions: chromedriver takes the capture of the pointer back
     * between two calls, which `WebDriverActions` makes for each move.
     *
     * @param non-empty-list<array{int, int}> $offsets
     */
    private function dragMarker(int $index, array $offsets): void
    {
        [$x, $y] = $this->numbers('centre(all(".shoppable-editor__marker")['.$index.'])');
        $move = static fn (int $left, int $top): array => ['type' => 'pointerMove', 'duration' => 50, 'x' => (int) $x + $left, 'y' => (int) $y + $top];

        $this->driver()->executeCustomCommand('/session/:sessionId/actions', 'POST', ['actions' => [[
            'type' => 'pointer',
            'id' => 'mouse',
            'parameters' => ['pointerType' => 'mouse'],
            'actions' => [
                $move(0, 0),
                ['type' => 'pointerDown', 'button' => 0],
                ...array_map(static fn (array $offset): array => $move(...$offset), $offsets),
                ['type' => 'pointerUp', 'button' => 0],
            ],
        ]]]);
    }

    private function element(string $selector): RemoteWebElement
    {
        return $this->driver()->findElement(WebDriverBy::cssSelector($selector));
    }

    private function key(string $key): void
    {
        new WebDriverActions($this->driver())->sendKeys(null, $key)->perform();
    }

    /**
     * What the application answered in JSON to the form just sent.
     */
    private function answer(string $path): mixed
    {
        $this->waitUntil('location.pathname === '.json_encode($path, \JSON_THROW_ON_ERROR).' && document.contentType === "application/json"');
        $body = $this->read('document.body.innerText');
        self::assertIsString($body);

        return json_decode($body, true, 8, \JSON_THROW_ON_ERROR);
    }

    /**
     * What the Content-Security-Policy of the page has blocked since it was opened.
     */
    private function violations(): mixed
    {
        return $this->async('new ReportingObserver((reports) => done(reports.map((report) => report.body.blockedURL)), { types: ["csp-violation"], buffered: true }).observe(); setTimeout(() => done([]), 300);');
    }

    private function axe(): mixed
    {
        $this->browser()->executeScript((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));

        return $this->async('axe.run(document, { runOnly: { type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"] } }).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error]));');
    }

    private function window(int $width, int $height): void
    {
        $this->cdp('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => false]);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function cdp(string $command, array $parameters): void
    {
        $this->driver()->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => $command, 'params' => $parameters]);
    }

    private function browser(): Client
    {
        self::assertInstanceOf(Client::class, self::$browser);

        return self::$browser;
    }

    private function driver(): RemoteWebDriver
    {
        $driver = $this->browser()->getWebDriver();
        self::assertInstanceOf(RemoteWebDriver::class, $driver);

        return $driver;
    }

    private function read(string $expression): mixed
    {
        return $this->browser()->executeScript(self::HELPERS.'return '.$expression);
    }

    /**
     * @return array{float, float}
     */
    private function numbers(string $expression): array
    {
        $numbers = $this->read($expression);
        self::assertIsArray($numbers);
        self::assertIsNumeric($numbers[0]);
        self::assertIsNumeric($numbers[1]);

        return [(float) $numbers[0], (float) $numbers[1]];
    }

    private function async(string $script): mixed
    {
        return $this->browser()->executeAsyncScript(self::HELPERS.'const done = arguments[arguments.length - 1]; '.$script);
    }

    private function waitUntil(string $condition): void
    {
        $this->browser()->wait(self::SECONDS, 50)->until(static fn (RemoteWebDriver $browser): bool => true === $browser->executeScript(self::HELPERS.'try { return Boolean('.$condition.'); } catch (e) { return false; }'), 'Never true: '.$condition);
    }
}
