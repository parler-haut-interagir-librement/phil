<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\LocaleBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The switcher and the offer in a headless Chrome: the keyboard, the headers the browser writes itself, a domain per
 * language, and what axe-core finds. The pages load no script.
 *
 * It needs a chromedriver that drives the installed Chrome, and the axe-core the PHIL UX kit installs in its own
 * tests/Browser with `npm ci`; it is skipped, with the reason, without them.
 */
#[CoversNothing]
final class LocaleSwitcherBrowserTest extends TestCase
{
    private const int PORT = 9266;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9666;

    private static ?WebServerManager $server = null;

    private static ?Client $chrome = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        if (!is_file(self::axe())) {
            self::markTestSkipped('Run npm ci in the tests/Browser of phil/ux-kit-bundle to install axe-core.');
        }

        new Filesystem()->remove([TestKernel::root().'/cache/browser', TestKernel::root().'/cache/domains']);

        foreach (['browser', 'domains'] as $environment) {
            $kernel = new TestKernel($environment, false);
            $kernel->boot();
            $kernel->resetDatabase();
            $kernel->shutdown();
        }

        $public = __DIR__.'/public';
        self::$server = new WebServerManager($public, 'localhost', self::PORT, $public.'/index.php', env: ['TMPDIR' => sys_get_temp_dir()]);
        self::$server->start();
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        self::$chrome?->quit();
        self::$chrome = null;
        self::$server?->quit();
        self::$server = null;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->send('Network.clearBrowserCookies');
        $this->send('Emulation.clearDeviceMetricsOverride');
        $this->speak('en-CA');
    }

    public function testALinkIsFollowedWithTheKeyboard(): void
    {
        $this->open('/en?b=2');
        $this->press(WebDriverKeys::TAB, WebDriverKeys::ENTER);

        self::assertSame(['fr', '/fr?b=2', 'Français', ''], $this->page());
    }

    public function testAChoiceIsPostedWithTheKeyboard(): void
    {
        $this->open('/plain?b=2');
        self::assertSame(['en', '/plain?b=2', 'English', ''], $this->page());
        $this->press(WebDriverKeys::TAB, WebDriverKeys::ENTER);

        self::assertSame(['fr', '/plain?b=2', 'Français', ''], $this->page());
        $this->open('/plain');
        self::assertSame(['fr', '/plain', 'Français', ''], $this->page());
    }

    public function testTheOfferEndsWithTheChoice(): void
    {
        $this->speak('de');
        $this->open('/plain');
        self::assertSame(1, $this->read('document.querySelectorAll(".phil-locale-offer").length'));
        $this->press(WebDriverKeys::TAB, WebDriverKeys::TAB, WebDriverKeys::ENTER);

        self::assertSame(['en', '/plain', 'English', ''], $this->page());
        self::assertSame(0, $this->read('document.querySelectorAll(".phil-locale-offer").length'));
    }

    public function testADomainPerLanguage(): void
    {
        $this->open('/plain', 'fr.localhost');
        $this->press(WebDriverKeys::TAB, WebDriverKeys::ENTER);
        self::assertSame(['en', '/plain', 'English'], \array_slice($this->page(), 0, 3));
        self::assertSame('en.localhost', $this->read('location.hostname'));

        $this->open('/fr/a-propos?remember', 'fr.localhost');
        $this->press(WebDriverKeys::TAB, WebDriverKeys::ENTER);
        self::assertSame(['en', '/en/about?remember=', 'English'], \array_slice($this->page(), 0, 3));
        self::assertSame('en.localhost', $this->read('location.hostname'));
    }

    #[DataProvider('appearances')]
    public function testThePageIsAccessible(string $name, string $value, string $path): void
    {
        $this->speak('de');
        $this->send('Emulation.setEmulatedMedia', ['features' => [['name' => $name, 'value' => $value]]]);
        $this->open($path);
        $this->chrome()->executeScript((string) file_get_contents(self::axe()));
        $violations = $this->chrome()->executeAsyncScript('const done = arguments[arguments.length - 1]; axe.run(document, {rules: {"landmark-one-main": {enabled: false}, "page-has-heading-one": {enabled: false}, region: {enabled: false}}}).then((results) => done(results.violations.map((one) => one.id + " " + one.nodes.map((node) => node.html).join(" "))), (error) => done(["" + error]));');
        $this->send('Emulation.setEmulatedMedia', ['features' => []]);

        self::assertSame([], $violations);
        self::assertSame(['fr', 'en', 'fr', 'en'], $this->read('[...document.querySelectorAll("li[lang], li [lang]")].map((one) => one.lang)'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function appearances(): iterable
    {
        yield 'light' => ['prefers-color-scheme', 'light', '/plain'];
        yield 'dark' => ['prefers-color-scheme', 'dark', '/plain'];
        yield 'forced colors' => ['forced-colors', 'active', '/plain'];
        yield 'without a stylesheet' => ['prefers-color-scheme', 'light', '/plain?bare'];
    }

    /**
     * A window of 1,280 at 400 %.
     */
    public function testANarrowPage(): void
    {
        $this->speak('de');
        $this->send('Emulation.setDeviceMetricsOverride', ['width' => 320, 'height' => 800, 'deviceScaleFactor' => 1, 'mobile' => false]);
        $this->open('/plain');

        self::assertLessThanOrEqual(320, $this->read('document.documentElement.scrollWidth'));
        self::assertGreaterThanOrEqual(24, $this->read('Math.min(...[...document.querySelectorAll("li button")].map((one) => one.getBoundingClientRect().height))'));
    }

    private static function axe(): string
    {
        return \dirname(__DIR__, 3).'/ux-kit-bundle/tests/Browser/node_modules/axe-core/axe.min.js';
    }

    /**
     * @return list<mixed> the language of the page, its address, the language its switcher marks, and the scripts it loads
     */
    private function page(): array
    {
        return [
            $this->read('document.documentElement.lang'),
            $this->read('location.pathname + location.search'),
            $this->read('document.querySelector("nav [aria-current]").textContent'),
            $this->read('[...document.scripts].map((one) => one.outerHTML).join()'),
        ];
    }

    private function speak(string $language): void
    {
        $this->send('Emulation.setUserAgentOverride', ['userAgent' => 'Mozilla/5.0 (Macintosh) Chrome', 'acceptLanguage' => $language]);
    }

    private function open(string $path, string $host = 'localhost'): void
    {
        $this->chrome()->request('GET', 'http://'.$host.':'.self::PORT.$path);
    }

    /**
     * Presses the keys on the page, then waits for the one that comes.
     */
    private function press(string ...$keys): void
    {
        $this->chrome()->executeScript('window.left = true');

        foreach ($keys as $key) {
            $this->chrome()->getKeyboard()->sendKeys($key);
        }

        $this->chrome()->wait(10, 50)->until(fn (): bool => true === $this->read('!window.left && "complete" === document.readyState'));
        self::assertNotNull($this->chrome()->findElement(WebDriverBy::cssSelector('nav')));
    }

    private function read(string $expression): mixed
    {
        return $this->chrome()->executeScript('return '.$expression);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function send(string $command, array $parameters = []): void
    {
        $driver = $this->chrome()->getWebDriver();
        self::assertInstanceOf(RemoteWebDriver::class, $driver);
        $driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => $command, 'params' => (object) $parameters]);
    }

    private function chrome(): Client
    {
        if (!self::$chrome instanceof Client) {
            $options = new ChromeOptions();
            $options->addArguments(['--headless=new', '--disable-gpu', '--no-sandbox', '--window-size=1280,900']);

            try {
                self::$chrome = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], 'http://localhost:'.self::PORT);
                self::$chrome->manage()->timeouts()->setScriptTimeout(30);
            } catch (Throwable $throwable) {
                self::markTestSkipped('No Chrome session starts: '.strtok($throwable->getMessage(), "\n"));
            }
        }

        return self::$chrome;
    }
}
