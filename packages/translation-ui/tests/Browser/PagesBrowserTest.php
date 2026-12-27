<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Tests\Functional\App\ArticleDocuments;
use Phil\TranslationUi\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The pages in a headless Chrome 320 pixels wide (a window of 1,280 pixels at 400 %), in English and in French: a page
 * does not scroll sideways, the keyboard alone reaches every control and scrolls the tables, no target is under 24
 * pixels, and axe-core finds nothing, when the browser suite of the PHIL UX kit installed it (`npm ci` in the kit's
 * tests/Browser).
 *
 * It needs a chromedriver that drives the installed Chrome; it is skipped, with the reason, when the session cannot
 * start.
 */
#[CoversNothing]
final class PagesBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9267;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9667;

    private const string SITE = 'http://'.self::HOST.':'.self::PORT;

    private const int WIDTH = 320;

    private const string ADMIN = '/admin/translations';

    private static ?WebServerManager $server = null;

    private ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        // The server's kernel is this one: its SQLite file is filled here.
        $kernel = new TestKernel('browser', true);
        $kernel->boot();
        $kernel->reset();

        $translations = $kernel->getContainer()->get('test.translations');
        self::assertInstanceOf(Translations::class, $translations);
        $french = LanguageTag::of('fr');
        $translations->prepare('article:1', ArticleDocuments::first(), LanguageTag::of('en'), $french);
        $translations->translate('article:1', $french, 'p1/text', 'La salle ouvre <b>lundi</b>, '.str_repeat('anticonstitutionnellement', 6));
        $translations->translate('article:1', $french, 'i1/caption', 'La salle');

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
    public function testAPageIsSoundOnANarrowScreen(string $language, string $path): void
    {
        $browser = $this->open($language, self::ADMIN.$path);

        self::assertSame($language, $browser->executeScript('return document.documentElement.lang;'));
        self::assertSame([], $browser->executeScript('return Array.from(document.querySelectorAll("button, textarea, nav a, input:not([type=hidden]):not([type=checkbox])")).filter((control) => { const box = control.getBoundingClientRect(); return box.width < 24 || box.height < 24; }).map((control) => control.outerHTML);'));
        $this->assertSound($browser);

        for ($stop = 0; $stop < 90; ++$stop) {
            $browser->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->executeScript('document.activeElement.dataset.reached = "true";');
        }

        self::assertSame([], $browser->executeScript('return Array.from(document.querySelectorAll("a[href], button, textarea, input:not([type=hidden])")).filter((control) => undefined === control.dataset.reached).slice(0, 5).map((control) => control.outerHTML);'));
        // A table wider than the screen scrolls in its own container, which the keyboard reaches.
        self::assertSame([], $browser->executeScript('return Array.from(document.querySelectorAll("[data-slot=table-container]")).filter((box) => box.scrollWidth > box.clientWidth && undefined === box.dataset.reached && !box.querySelector("[data-reached]")).map((box) => box.outerHTML.slice(0, 200));'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        foreach (['en', 'fr'] as $language) {
            foreach (['/', '/documents/article:1', '/documents/article:1/fr?key=p1/text', '/documents/messages:messages/fr?key=m'.hash('xxh128', 'stars').'/text', '/documents/article:1/fr/preview?key=p1/text', '/review/fr', '/review/fr-CA', '/publication/fr'] as $path) {
                yield $path.' in '.$language => [$language, $path];
            }
        }
    }

    /**
     * From the page of the site to the translation and back, with the keyboard, in a real session.
     */
    public function testATextIsTranslatedFromThePageOfTheSite(): void
    {
        $browser = $this->open('en', self::ADMIN.'/');
        $browser->findElement(WebDriverBy::cssSelector('form button'))->sendKeys(WebDriverKeys::ENTER);
        $browser->wait(10)->until(static fn (): bool => self::SITE.'/' === $browser->getCurrentURL());
        $browser->request('GET', self::SITE.'/fr/page');
        $marks = 'return document.querySelectorAll(".phil-translation-mark").length;';
        self::assertGreaterThan(8, $browser->executeScript($marks));
        $this->assertSound($browser);

        // More than one buffer, sent after the session is closed.
        $file = $browser->executeAsyncScript('const done = arguments[arguments.length - 1]; fetch("/fr/export.csv", {headers: {Accept: "text/html"}}).then((answer) => answer.text()).then((text) => done([text.length, Array.from(text).filter((sign) => sign.codePointAt(0) > 0xFFFF).length]));');
        self::assertIsArray($file);
        self::assertSame(0, $file[1]);
        self::assertGreaterThan(8192, $file[0]);

        $browser->findElement(WebDriverBy::cssSelector('article h2 .phil-translation-mark'))->sendKeys(WebDriverKeys::ENTER);
        $browser->findElement(WebDriverBy::id('phil-translation-target'))->sendKeys('Une nouvelle salle');
        $browser->findElement(WebDriverBy::cssSelector('button[value=save]'))->sendKeys(WebDriverKeys::ENTER);
        $browser->waitForVisibility('[role=status]');
        $browser->findElement(WebDriverBy::cssSelector('a[href="/fr/page"]'))->sendKeys(WebDriverKeys::ENTER);
        self::assertStringEndsWith('Une nouvelle salle', $browser->findElement(WebDriverBy::cssSelector('article h2'))->getText());

        $browser->request('GET', self::SITE.self::ADMIN.'/');
        $browser->findElement(WebDriverBy::cssSelector('form button'))->sendKeys(WebDriverKeys::ENTER);
        $browser->waitForElementToContain('form button', 'Show the links on the site');
        $browser->request('GET', self::SITE.'/fr/page');
        self::assertSame(0, $browser->executeScript($marks));
    }

    /**
     * The preview opens on the text it was asked for.
     */
    public function testTheTextAskedForIsInView(): void
    {
        $browser = $this->open('en', self::ADMIN.'/documents/article:1/fr/preview?key=i1/caption#phil-translated');

        self::assertTrue($browser->executeScript('const box = document.getElementById("phil-translated").getBoundingClientRect(); return box.height > 0 && box.top >= 0 && box.bottom <= window.innerHeight;'));
    }

    private function open(string $language, string $path): Client
    {
        $options = new ChromeOptions();
        $options->addArguments(['--headless=new', '--disable-gpu', '--no-sandbox']);
        // A window of Chrome is 500 pixels wide at least: only the emulated screen is as narrow as asked.
        $options->setExperimentalOption('mobileEmulation', ['deviceMetrics' => ['width' => self::WIDTH, 'height' => 800, 'pixelRatio' => 1.0, 'touch' => false, 'mobile' => false]]);
        $options->setExperimentalOption('prefs', ['intl.accept_languages' => $language]);

        try {
            $this->browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], self::SITE);
        } catch (Throwable $throwable) {
            $this->browser = null;
            self::markTestSkipped('No Chrome session starts: '.strtok($throwable->getMessage(), "\n"));
        }

        $this->browser->request('GET', self::SITE.$path);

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
