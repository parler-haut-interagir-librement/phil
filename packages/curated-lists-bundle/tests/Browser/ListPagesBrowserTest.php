<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Exception\WebDriverException;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Tests\Functional\App\TestKernel;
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

    private const int PORT = 9229;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9629;

    private const int WIDTH = 320;

    private static ?WebServerManager $server = null;

    private static string $public = '';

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

        $lists = $kernel->getContainer()->get(CuratedLists::class);
        Assert::assertInstanceOf(CuratedLists::class, $lists);
        self::$public = $lists->create('bob', new ListDefinition('قائمة الألعاب', 'Une description', Access::Open, true))->id;
        self::$own = $lists->create('ada', new ListDefinition('Jeux', 'Pour jouer', Access::Closed, true))->id;

        foreach (['chess', 'secret', 'go', 'risk'] as $game) {
            $lists->add('bob', self::$public, new ItemRef('game', $game), 'Une note');
            $lists->add('ada', self::$own, new ItemRef('game', $game), 'Une note');
        }

        $lists->add('ada', self::$public, new ItemRef('game', 'catan'));
        $lists->inviteCollaborator('ada', self::$own, 'layla');
        $lists->acceptInvitation('layla', self::$own);

        $shared = $lists->create('bob', new ListDefinition('À deux'));
        $lists->inviteCollaborator('bob', $shared->id, 'ada');
        $lists->acceptInvitation('ada', $shared->id);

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
        $this->signIn($browser);
        self::assertSame($language, $browser->executeScript('return document.documentElement.lang;'));
        $this->assertSound($browser);

        // Spaces pass the browser's own check, and the server refuses them: the field names its error.
        $this->submit($browser, '#phil-curated-lists-title', '  '.WebDriverKeys::ENTER);
        $this->assertErrorOf($browser, '#phil-curated-lists-title');

        $browser->executeScript('document.querySelector("#phil-curated-lists-title").value = "";');
        $this->submit($browser, '#phil-curated-lists-title', 'Amis'.WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');
        self::assertSame('Amis', $browser->findElement(WebDriverBy::cssSelector('h1'))->getText());
        $this->assertSound($browser);

        $browser->request('GET', '/lists/add/game/chess');
        $this->assertSound($browser);
        $this->submit($browser, 'button[type=submit]', WebDriverKeys::ENTER);
        $browser->waitFor('[role=alert]');
        $this->assertSound($browser);
        $this->submit($browser, '#phil-curated-lists-open', 'https://example.com/'.WebDriverKeys::ENTER);
        $this->assertErrorOf($browser, '#phil-curated-lists-open');
        $browser->executeScript('document.querySelector("#phil-curated-lists-open").value = "";');
        $this->type($browser, 'input[name="lists[]"]', WebDriverKeys::SPACE);
        $this->submit($browser, 'button[type=submit]', WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');
        $this->assertSound($browser);

        $browser->request('GET', '/lists/with/game/chess');
        $this->assertSound($browser);
    }

    #[DataProvider('languages')]
    public function testAnOwnerArrangesAListWithTheKeyboard(string $language): void
    {
        $browser = $this->browser($language);
        $this->signIn($browser);
        $browser->request('GET', '/lists/'.self::$own.'?page=2');
        // The browser draws the number of the item: 3 and 4, on the second page.
        self::assertSame([3, 4], $browser->executeScript('return Array.from(document.querySelectorAll("ol > li"), (item) => item.value);'));
        self::assertStringContainsString('لعبة', $this->nameOf($browser, 'ol a[aria-label]'));
        self::assertStringContainsString('ليلى', $this->nameOf($browser, 'button[aria-label]'));
        $this->assertSound($browser);

        $this->submit($browser, 'ol a[aria-label]', WebDriverKeys::ENTER);
        $browser->waitFor('#phil-curated-lists-place');
        $this->assertSound($browser);
        $browser->executeScript('const place = document.querySelector("#phil-curated-lists-place"); place.value = ""; place.form.noValidate = true;');
        $this->submit($browser, '#phil-curated-lists-place', '9'.WebDriverKeys::ENTER);
        $this->assertErrorOf($browser, '#phil-curated-lists-place');
        $browser->executeScript('document.querySelector("#phil-curated-lists-place").value = "";');
        $this->submit($browser, '#phil-curated-lists-place', '1'.WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');
        self::assertSame('لعبة', $browser->findElement(WebDriverBy::cssSelector('ol > li[value="1"] bdi'))->getText());
        $this->assertSound($browser);

        $this->submit($browser, 'button[aria-label]', WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');
        self::assertCount(0, $browser->findElements(WebDriverBy::cssSelector('button[aria-label]')));
        $this->submit($browser, '#phil-curated-lists-member', 'Ghost'.WebDriverKeys::ENTER);
        $this->assertErrorOf($browser, '#phil-curated-lists-member');

        $this->type($browser, 'summary', WebDriverKeys::ENTER);
        self::assertTrue($browser->findElement(WebDriverBy::cssSelector('details button'))->isDisplayed());
        $this->assertSound($browser);
        $this->submit($browser, 'details button', WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');
        self::assertCount(1, $browser->findElements(WebDriverBy::cssSelector('main ul a')));
        $this->assertSound($browser);
    }

    #[DataProvider('languages')]
    public function testAnInvitedMemberAnswersWithTheKeyboard(string $language): void
    {
        $kernel = new TestKernel('browser', true);
        $kernel->boot();

        $lists = $kernel->getContainer()->get(CuratedLists::class);
        self::assertInstanceOf(CuratedLists::class, $lists);

        foreach (['ألعاب قصيرة', 'Jeux de société coopératifs'] as $title) {
            $lists->inviteCollaborator('bob', $lists->create('bob', new ListDefinition($title, 'Une description'))->id, 'ada');
        }

        $kernel->shutdown();

        $browser = $this->browser($language);
        $this->signIn($browser);
        self::assertStringContainsString('ألعاب قصيرة', $this->nameOf($browser, 'button[value=accept]'));
        $this->assertSound($browser);

        $this->submit($browser, 'button[value=decline]', WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');
        self::assertStringContainsString('coopératifs', $this->nameOf($browser, 'button[value=accept]'));
        $this->submit($browser, 'button[value=accept]', WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');
        self::assertSame('Jeux de société coopératifs', $browser->findElement(WebDriverBy::cssSelector('h1'))->getText());
        $this->assertSound($browser);

        $browser->request('GET', '/lists/'.self::$own);
        $this->submit($browser, '#phil-curated-lists-member', 'Bob'.WebDriverKeys::ENTER);
        $browser->waitFor('h3');
        $this->assertSound($browser);
    }

    #[DataProvider('languages')]
    public function testAContributorReadsAListOfAnother(string $language): void
    {
        $browser = $this->browser($language);
        $this->signIn($browser);

        foreach (['', '?page=2', '?page=3'] as $page) {
            $browser->request('GET', '/lists/'.self::$public.$page);
            self::assertStringNotContainsString('secret', $browser->getPageSource());
            $this->assertSound($browser);
        }

        self::assertStringContainsString('Catan', $this->nameOf($browser, 'ol a[aria-label]'));
    }

    #[DataProvider('languages')]
    public function testAVisitorReadsAPublicList(string $language): void
    {
        $browser = $this->browser($language);

        foreach (['/lists/'.self::$public, '/lists/'.self::$public.'?page=2', '/lists/with/game/chess'] as $page) {
            $browser->request('GET', $page);
            self::assertStringNotContainsString('secret', $browser->getPageSource());
            $this->assertSound($browser);
        }

        // A title in Arabic among words in another language: isolated, and read from the right.
        self::assertSame('rtl', $browser->executeScript('return Array.from(document.querySelectorAll("bdi")).filter((name) => /[\u0600-\u06ff]/.test(name.textContent)).map((name) => getComputedStyle(name).direction)[0];'));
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

    /**
     * Sends keys that leave the page, and waits for the next one.
     */
    private function submit(Client $browser, string $selector, string $keys): void
    {
        $browser->executeScript('window.philLeaving = true;');
        $this->type($browser, $selector, $keys);
        $browser->wait()->until(static function () use ($browser): bool {
            try {
                return true === $browser->executeScript('return undefined === window.philLeaving && "complete" === document.readyState;');
            } catch (WebDriverException) {
                // Chrome answers with an error between two pages.
                return false;
            }
        });
    }

    /**
     * The field names the error the page announces.
     */
    private function assertErrorOf(Client $browser, string $selector): void
    {
        $browser->waitFor('[role=alert]');
        $field = $browser->findElement(WebDriverBy::cssSelector($selector));
        self::assertSame('true', $field->getAttribute('aria-invalid'));
        self::assertContains($browser->findElement(WebDriverBy::cssSelector('[role=alert]'))->getAttribute('id'), explode(' ', (string) $field->getAttribute('aria-describedby')));
        $this->assertSound($browser);
    }

    /**
     * The browser sends the name and the password of an address only once it was asked for them, as this page does.
     */
    private function signIn(Client $browser): void
    {
        $browser->request('GET', \sprintf('http://ada:pass@%s:%d/lists/', self::HOST, self::PORT));
    }

    private function nameOf(Client $browser, string $selector): string
    {
        return (string) $browser->findElement(WebDriverBy::cssSelector($selector))->getAttribute('aria-label');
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
