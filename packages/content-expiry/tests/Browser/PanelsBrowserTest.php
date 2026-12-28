<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Tests\Functional\App\TestKernel;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The four templates in a headless Chrome 320 pixels wide (a window of 1,280 pixels at 400 %), in English and in French:
 * the page does not scroll sideways, the keyboard alone reaches every control and scrolls the tables, no target is under
 * 24 pixels, and axe-core finds nothing, when the browser suite of the PHIL UX kit installed it (`npm ci` in the kit's
 * tests/Browser).
 *
 * It needs a chromedriver that drives the installed Chrome; it is skipped, with the reason, when the session cannot
 * start.
 */
#[CoversNothing]
final class PanelsBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9266;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9666;

    private const int WIDTH = 320;

    private static ?WebServerManager $server = null;

    /** @var array<string, string> the address of the page, by state of its content */
    private static array $paths = [];

    private ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        // The server's kernel is this one: its SQLite file is filled here.
        $kernel = new TestKernel('browser', true);
        $kernel->boot();
        $kernel->resetDatabase();

        $contents = $kernel->getContainer()->get('test.contents');
        $store = $kernel->getContainer()->get('test.store');
        self::assertInstanceOf(ContentManager::class, $contents);
        self::assertInstanceOf(ExpiryStore::class, $store);

        $online = $contents->create('procedure', 'fr', ['excerptTitle' => 'Titre', 'slug' => 'titre']);
        $contents->edit($online, 'en', ['excerptTitle' => 'Title']);
        $contents->publish($online, 'fr');
        $contents->publish($online, 'en');

        $record = $store->find($page = Publication::of($online, 'fr'));
        $store->save(new ExpiryRecord($page, revision: $record->revision ?? 0, reviewer: 'ada', reviewEveryDays: 30, verifiedAt: World::at('2027-01-01'), verifiedBy: 'ada', verifiedVersion: 1, nextReviewAt: World::at('2027-02-01'), expiresAt: World::at('2027-03-01'), action: 'move', target: 'archives', blockedReason: 'The content has a draft in progress, which the move would publish.'));
        $embargoed = $contents->create('procedure', 'fr', ['excerptTitle' => 'Titre']);
        $store->save(new ExpiryRecord(Publication::of($embargoed, 'fr'), visibleFrom: World::at('2027-04-01'), expiresAt: World::at('2027-05-01'), action: 'unpublish'));
        self::$paths = ['online' => '/panels/procedure/'.$online->resourceId.'/fr', 'embargoed' => '/panels/procedure/'.$embargoed->resourceId.'/fr'];
        $kernel->shutdown();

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

    #[DataProvider('pages')]
    public function testThePanelsAreSoundOnANarrowScreen(string $language, string $state): void
    {
        $browser = $this->open($language, $state);

        self::assertSame($language, $browser->executeScript('return document.documentElement.lang;'));
        self::assertSame([], $browser->executeScript('return Array.from(document.querySelectorAll("button, select, input:not([type=hidden]):not([type=checkbox])")).filter((control) => { const box = control.getBoundingClientRect(); return box.width < 24 || box.height < 24; }).map((control) => control.outerHTML);'));
        // A table read by a screen reader: a header for each row and each column.
        self::assertSame([], $browser->executeScript('return Array.from(document.querySelectorAll("table")).filter((table) => !table.caption || table.querySelector("thead th:not([scope=col])") || table.querySelector("tbody tr:not(:has(th[scope=row]))")).map((table) => table.outerHTML);'));
        $this->assertSound($browser);
    }

    #[DataProvider('pages')]
    public function testTheKeyboardAloneIsEnough(string $language, string $state): void
    {
        $browser = $this->open($language, $state);
        $reached = [];

        for ($stop = 0; $stop < 60; ++$stop) {
            $browser->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $reached[] = $browser->executeScript('const active = document.activeElement; active.dataset.reached = "true"; return active.tagName;');
        }

        self::assertContains('BUTTON', $reached);
        self::assertSame([], $browser->executeScript('return Array.from(document.querySelectorAll("button, select, input:not([type=hidden])")).filter((control) => undefined === control.dataset.reached).map((control) => control.outerHTML);'));
        // A table wider than the screen scrolls in its own container, which the keyboard reaches.
        self::assertSame([], $browser->executeScript('return Array.from(document.querySelectorAll("[data-slot=table-container]")).filter((box) => box.scrollWidth > box.clientWidth && undefined === box.dataset.reached && !box.querySelector("[data-reached]")).map((box) => box.outerHTML.slice(0, 200));'));
    }

    public function testALanguageIsAttestedWithTheKeyboard(): void
    {
        $browser = $this->open('en', 'online');
        $browser->executeScript('document.querySelector("form[action=\'/verify\']").addEventListener("submit", (event) => { event.preventDefault(); window.sent = Array.from(new FormData(event.target)).map((entry) => entry.join("=")); });');
        $browser->findElement(WebDriverBy::cssSelector('input[name="versions[fr]"]'))->sendKeys(WebDriverKeys::SPACE);
        $browser->findElement(WebDriverBy::cssSelector('form[action="/verify"] button'))->sendKeys(WebDriverKeys::ENTER);

        self::assertSame(['_token=token-"1"', 'versions[fr]=1'], $browser->executeScript('return window.sent;'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        foreach (['en', 'fr'] as $language) {
            foreach (['online', 'embargoed'] as $state) {
                yield $state.' in '.$language => [$language, $state];
            }
        }
    }

    private function open(string $language, string $state): Client
    {
        $options = new ChromeOptions();
        $options->addArguments(['--headless=new', '--disable-gpu', '--no-sandbox']);
        // A window of Chrome is 500 pixels wide at least: only the emulated screen is as narrow as asked.
        $options->setExperimentalOption('mobileEmulation', ['deviceMetrics' => ['width' => self::WIDTH, 'height' => 800, 'pixelRatio' => 1.0, 'touch' => false, 'mobile' => false]]);
        $options->setExperimentalOption('prefs', ['intl.accept_languages' => $language]);

        try {
            $this->browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], 'http://'.self::HOST.':'.self::PORT);
        } catch (Throwable $throwable) {
            $this->browser = null;
            self::markTestSkipped('No Chrome session starts: '.strtok($throwable->getMessage(), "\n"));
        }

        $this->browser->request('GET', self::$paths[$state] ?? '');

        return $this->browser;
    }

    /**
     * The page fits the screen, and axe-core finds nothing in it.
     */
    private function assertSound(Client $browser): void
    {
        $widths = $browser->executeScript('return [document.documentElement.scrollWidth, window.innerWidth];');
        self::assertIsArray($widths);
        self::assertSame(self::WIDTH, $widths[1]);
        self::assertLessThanOrEqual(self::WIDTH, $widths[0], 'The page scrolls sideways at 320 pixels.');
        $axe = \dirname(__DIR__, 3).'/ux-kit-bundle/tests/Browser/node_modules/axe-core/axe.min.js';

        if (!is_file($axe)) {
            return;
        }

        // The container of the kit's table has no tabindex: Chrome gives the keyboard any scroller without a control of its
        // own, which the test of the keyboard checks and axe does not know.
        $browser->executeScript((string) file_get_contents($axe));
        $browser->manage()->timeouts()->setScriptTimeout(30);
        $violations = $browser->executeAsyncScript('const done = arguments[arguments.length - 1]; axe.run(document, {runOnly: {type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]}, rules: {"scrollable-region-focusable": {enabled: false}}}).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error]));');
        self::assertSame([], $violations);
    }
}
