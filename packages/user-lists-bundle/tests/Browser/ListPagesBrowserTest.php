<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserLists;
use Phil\UserLists\Visibility;
use Phil\UserListsBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The pages, in their own layout, in a headless Chrome 320 pixels wide (a window of 1,280 pixels at 400 %), in English
 * and in French, with the keyboard alone: no page scrolls sideways, and axe-core finds nothing, when the browser suite of
 * the PHIL UX kit installed it (`npm ci` in the kit's tests/Browser).
 *
 * It needs a chromedriver that drives the installed Chrome; it is skipped, with the reason, when the session cannot
 * start.
 */
#[CoversNothing]
final class ListPagesBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9228;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9628;

    private const int WIDTH = 320;

    private static ?WebServerManager $server = null;

    private static string $shared = '';

    private static string $own = '';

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
    protected function setUp(): void
    {
        // The server's kernel is this one: its SQLite file is filled here.
        $kernel = new TestKernel('browser', true);
        $kernel->boot();
        $kernel->resetDatabase();

        $lists = $kernel->getContainer()->get(UserLists::class);
        Assert::assertInstanceOf(UserLists::class, $lists);
        self::$shared = $lists->create('bob', new ListDefinition('Table du jeudi', 'Une description', Visibility::Shared))->id;
        $lists->addMany('bob', self::$shared, ['layla', 'ghost', 'cleo']);
        $players = $lists->create('ada', new ListDefinition('Joueurs'))->id;
        $lists->addMany('ada', $players, ['bob', 'cleo', 'dan', 'eve', 'finn']);
        self::$own = $players;
        $kernel->shutdown();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->browser?->quit();
        $this->browser = null;
    }

    #[DataProvider('languages')]
    public function testAMemberKeepsTheirListsWithTheKeyboard(string $language): void
    {
        $browser = $this->browser($language);
        $browser->request('GET', \sprintf('http://ada:pass@%s:%d/lists/', self::HOST, self::PORT));
        self::assertSame($language, $browser->executeScript('return document.documentElement.lang;'));
        $this->assertSound($browser);

        // Spaces pass the browser's own check, and the server refuses them: the field names its error.
        $this->type($browser, '#phil-user-lists-title', '  '.WebDriverKeys::ENTER);
        $browser->waitFor('[role=alert]');
        self::assertSame($browser->findElement(WebDriverBy::cssSelector('[role=alert]'))->getText(), $browser->executeScript('return document.getElementById(document.querySelector("#phil-user-lists-title").getAttribute("aria-describedby")).textContent;'));
        self::assertSame('true', $browser->findElement(WebDriverBy::id('phil-user-lists-title'))->getAttribute('aria-invalid'));
        $this->assertSound($browser);

        $browser->executeScript('document.querySelector("#phil-user-lists-title").value = "";');
        $this->type($browser, '#phil-user-lists-title', 'Amis'.WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');
        self::assertSame('Amis', $browser->findElement(WebDriverBy::cssSelector('h1'))->getText());
        $this->assertSound($browser);

        $browser->request('GET', '/lists/add/layla');
        $this->assertSound($browser);
        $this->type($browser, 'li:last-child input[name="lists[]"]', WebDriverKeys::SPACE);
        $this->type($browser, 'button[type=submit]', WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');
        self::assertTrue($browser->findElement(WebDriverBy::cssSelector('li:last-child input[name="lists[]"]'))->isSelected());
        $this->assertSound($browser);

        $browser->request('GET', '/lists/'.self::$own.'?page=2');
        $this->assertSound($browser);

        $browser->request('GET', '/lists/');
        $this->type($browser, 'main ul li:last-child a', WebDriverKeys::ENTER);
        $browser->waitFor('button[aria-label]');
        self::assertStringContainsString('ليلى', (string) $browser->findElement(WebDriverBy::cssSelector('button[aria-label]'))->getAttribute('aria-label'));
        $this->assertSound($browser);
        $this->type($browser, 'button[aria-label]', WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');

        $this->type($browser, 'summary', WebDriverKeys::ENTER);
        self::assertTrue($browser->findElement(WebDriverBy::cssSelector('details button'))->isDisplayed());
        $this->assertSound($browser);
        $this->type($browser, 'details button', WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');
        self::assertCount(1, $browser->findElements(WebDriverBy::cssSelector('main ul a')));
        $this->assertSound($browser);
    }

    #[DataProvider('languages')]
    public function testAVisitorReadsASharedList(string $language): void
    {
        $browser = $this->browser($language);

        foreach (['', '?page=2', '/feed', '/feed?after=2'] as $page) {
            $browser->request('GET', '/lists/'.self::$shared.$page);
            self::assertStringNotContainsString('ghost', $browser->getPageSource());
            $this->assertSound($browser);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['en'];

        yield 'French' => ['fr'];
    }

    /**
     * Sends keys to an element the Tab key reaches.
     */
    private function type(Client $browser, string $selector, string $keys): void
    {
        self::assertTrue($browser->executeScript('return document.querySelector(arguments[0]).tabIndex >= 0;', [$selector]), $selector);
        $browser->findElement(WebDriverBy::cssSelector($selector))->sendKeys($keys);
    }

    private function browser(string $language): Client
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

        $browser->executeScript((string) file_get_contents($axe));
        $browser->manage()->timeouts()->setScriptTimeout(30);
        $violations = $browser->executeAsyncScript('const done = arguments[arguments.length - 1]; axe.run(document, {runOnly: {type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]}}).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error]));');
        self::assertSame([], $violations);
    }
}
