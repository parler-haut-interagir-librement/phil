<?php

declare(strict_types=1);

namespace Phil\DataTableBundle\Tests\Browser;

use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;

/**
 * The table in a real Chrome, driven by the chromedriver of the system, on the page of the functional application
 * served by PHP's built-in server: the filters and the columns through Live Component, the focus given back after
 * each render, and the question of an action as a modal dialog that Escape dismisses. Run apart, like Infection:
 * `composer test:browser`.
 */
#[CoversNothing]
final class DataTableBrowserTest extends TestCase
{
    private const string HOST = '127.0.0.1';

    private const int PORT = 9181;

    /** The port of chromedriver, away from its default, which another suite may hold. */
    private const int DRIVER_PORT = 9616;

    private const int SECONDS = 10;

    private static ?WebServerManager $server = null;

    private static ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        if (!is_file(__DIR__.'/node_modules/@hotwired/stimulus/dist/stimulus.js')) {
            self::markTestSkipped('Stimulus is missing: run `npm ci --ignore-scripts` in '.__DIR__.'.');
        }

        self::$server = new WebServerManager(__DIR__, self::HOST, self::PORT, __DIR__.'/router.php');
        self::$server->start();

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
        $this->browser()->request('GET', '/browser?size=10');
        $this->waitUntil('document.documentElement.dataset.started === "true"');
        $this->waitUntil('null !== window.application.getControllerForElementAndIdentifier(document.querySelector("section.phil-data-table"), "live")');
    }

    public function testAFilterTypedAndSubmittedNarrowsTheTableAndKeepsTheFocus(): void
    {
        $this->waitForStatus('60 résultats.');
        $search = $this->browser()->findElement(WebDriverBy::cssSelector('input[type=search]'));
        $search->click();
        $search->sendKeys('Book 1');
        // The model of a field follows its typing after Live Component's debounce, as it does for a person.
        usleep(400_000);
        $search->sendKeys(WebDriverKeys::ENTER);

        $this->waitForStatus('10 résultats.');
        $address = $this->read('location.search');
        self::assertIsString($address);
        self::assertStringContainsString('filters', $address);
        $this->waitUntil('document.activeElement.dataset.philFocus === "filter:q"');
    }

    public function testAColumnIsHiddenAndTheFocusStaysOnItsCheckbox(): void
    {
        $headings = $this->read('document.querySelectorAll("thead th").length');
        self::assertIsInt($headings);
        $this->browser()->findElement(WebDriverBy::cssSelector('.phil-data-table__columns summary'))->click();
        $this->browser()->findElement(WebDriverBy::cssSelector('input[data-phil-focus="column:pages"]'))->click();

        $this->waitUntil(\sprintf('document.querySelectorAll("thead th").length === %d', $headings - 1));
        $this->waitUntil('document.activeElement.dataset.philFocus === "column:pages"');
        self::assertFalse($this->read('document.querySelector(\'input[data-phil-focus="column:pages"]\').checked'));
        self::assertTrue($this->read('document.querySelector(".phil-data-table__columns").open'), 'the list of columns stays open');
    }

    public function testASortedHeadingKeepsTheFocus(): void
    {
        $this->browser()->findElement(WebDriverBy::cssSelector('button[data-phil-focus="sort:title"]'))->click();

        $this->waitUntil('document.querySelector("tbody th[scope=row]").textContent.trim().startsWith("Book 60")');
        $this->waitUntil('document.activeElement.dataset.philFocus === "sort:title"');
    }

    public function testTheQuestionOfAnActionIsAModalDialogThatEscapeDismisses(): void
    {
        $ask = 'a[data-phil-focus="ask:archive:1"]';
        $this->browser()->findElement(WebDriverBy::cssSelector($ask))->click();

        $this->waitUntil('document.querySelector("dialog.phil-data-table__dialog")?.matches(":modal") === true');
        $this->waitUntil('document.activeElement.dataset.phil__dataTableBundle__tableTarget === "dismiss" || document.activeElement.getAttribute("data-phil--data-table-bundle--table-target") === "dismiss"');

        $this->browser()->getKeyboard()->sendKeys(WebDriverKeys::ESCAPE);

        $this->waitUntil('document.querySelector("dialog.phil-data-table__dialog") === null');
        $this->waitUntil(\sprintf('document.activeElement.matches(%s)', json_encode($ask, \JSON_THROW_ON_ERROR)));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function schemes(): iterable
    {
        yield 'light, on its own values' => ['light', false];
        yield 'light, with PHIL UX' => ['light', true];
        yield 'dark, with PHIL UX' => ['dark', true];
    }

    /**
     * The fill of a selected row is close to the surface: its edge reaches 3:1 on both sides, its text 4.5:1 on the fill
     * (WCAG 1.4.11 and 1.4.3), in columns as in stacked blocks, and nothing moves.
     */
    #[DataProvider('schemes')]
    public function testASelectedRowHasAnEdgeAtThreeToOne(string $scheme, bool $withPhilUx): void
    {
        $sheet = __DIR__.'/../../../ux-css/dist/phil-ux.css';

        if ($withPhilUx && !is_file($sheet)) {
            self::markTestSkipped('phil/ux-css is not next to this bundle.');
        }

        // Panther asks for reduced motion, under which ux-css makes each change a very short transition: a measure would
        // read its start.
        $this->emulate([['name' => 'prefers-color-scheme', 'value' => $scheme], ['name' => 'prefers-reduced-motion', 'value' => 'no-preference']]);

        try {
            if ($withPhilUx) {
                $this->browser()->executeScript('const style = document.createElement("style"); style.textContent = arguments[0]; document.head.prepend(style);', [(string) file_get_contents($sheet)]);
            }

            // Each colour painted on a pixel, whatever space it is written in, then the ratio of WCAG.
            $this->browser()->executeScript(<<<'SCRIPT'
                const context = document.createElement("canvas").getContext("2d", {willReadFrequently: true});
                const luminance = (colour) => {
                    context.clearRect(0, 0, 1, 1);
                    context.fillStyle = colour;
                    context.fillRect(0, 0, 1, 1);
                    const [red, green, blue] = [...context.getImageData(0, 0, 1, 1).data].map((part) => part / 255).map((part) => part <= 0.04045 ? part / 12.92 : ((part + 0.055) / 1.055) ** 2.4);
                    return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
                };
                window.ratio = (one, other) => {
                    const [light, dark] = [luminance(one), luminance(other)].sort((a, b) => b - a);
                    return (light + 0.05) / (dark + 0.05);
                };
                window.row = document.querySelector(".phil-data-table__row");
                window.look = getComputedStyle(window.row);
                window.surface = arguments[0] ? getComputedStyle(document.documentElement).backgroundColor : "#fff";
                window.boxes = () => JSON.stringify([...document.querySelectorAll(".phil-data-table__row > *")].map((cell) => cell.getBoundingClientRect()));
                SCRIPT, [$withPhilUx]);

            foreach (['', '30rem'] as $width) {
                // Measured in one script: a cover that finishes loading between two would move the cells.
                $this->browser()->executeScript('window.row.classList.remove("is-selected"); document.querySelector(".phil-data-table").style.width = arguments[0]; window.before = window.boxes(); window.plain = window.look.outlineStyle; window.row.classList.add("is-selected"); window.still = window.boxes() === window.before;', [$width]);

                self::assertSame(['none', 'solid', '2px', '-2px'], $this->read('[plain, look.outlineStyle, look.outlineWidth, look.outlineOffset]'));
                self::assertTrue($this->read('ratio(look.outlineColor, surface) >= 3 && ratio(look.outlineColor, look.backgroundColor) >= 3'), 'the edge');
                self::assertTrue($this->read('ratio(look.color, look.backgroundColor) >= 4.5'), 'the text');
                self::assertTrue($this->read('still'), 'nothing moves');
            }
        } finally {
            $this->emulate([]);
        }
    }

    public function testASelectedRowKeepsItsEdgeWhereColoursAreForced(): void
    {
        $this->emulate([['name' => 'forced-colors', 'value' => 'active']]);

        try {
            $this->browser()->executeScript('window.row = document.querySelector(".phil-data-table__row"); window.row.classList.add("is-selected"); const probe = document.createElement("i"); probe.style.color = "CanvasText"; document.body.append(probe); window.text = getComputedStyle(probe).color;');

            self::assertSame(['solid', true], $this->read('[getComputedStyle(row).outlineStyle, getComputedStyle(row).outlineColor === text]'));
        } finally {
            $this->emulate([]);
        }
    }

    /**
     * @param list<array{name: string, value: string}> $features
     */
    private function emulate(array $features): void
    {
        $driver = $this->browser()->getWebDriver();
        self::assertInstanceOf(RemoteWebDriver::class, $driver);
        $driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => 'Emulation.setEmulatedMedia', 'params' => ['features' => $features]]);
    }

    private function waitForStatus(string $text): void
    {
        $this->waitUntil(\sprintf('document.querySelector("section.phil-data-table [role=status]").textContent.trim() === %s', json_encode($text, \JSON_THROW_ON_ERROR)));
    }

    private function browser(): Client
    {
        self::assertInstanceOf(Client::class, self::$browser);

        return self::$browser;
    }

    private function read(string $expression): mixed
    {
        return $this->browser()->executeScript('return '.$expression);
    }

    private function waitUntil(string $condition): void
    {
        $this->browser()->wait(self::SECONDS, 100)->until(static fn (RemoteWebDriver $browser): bool => true === $browser->executeScript('try { return Boolean('.$condition.'); } catch (e) { return false; }'), 'Never true: '.$condition);
    }
}
