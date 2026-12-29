<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Browser;

use DateTimeImmutable;
use DateTimeZone;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\CarpoolBundle\Application\CarpoolEvents;
use Phil\CarpoolBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The carpool in a headless Chrome 320 pixels wide, with JavaScript off for the pages: a ride offered, asked for and
 * accepted from the keyboard alone, on pages that fit without a horizontal scroll and in which axe-core finds nothing,
 * when the browser suite of the PHIL UX kit installed it (`npm ci` in the kit's tests/Browser).
 *
 * It needs a chromedriver that drives the installed Chrome; it is skipped, with the reason, when the session cannot
 * start.
 */
#[CoversNothing]
final class CarpoolBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9197;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9597;

    private const int WIDTH = 320;

    private static ?WebServerManager $server = null;

    private ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        // The server's kernel is this one: its SQLite file is filled here, for an event three weeks from now.
        $kernel = new TestKernel('browser', true);
        $kernel->boot();
        $kernel->resetDatabase();

        $events = $kernel->getContainer()->get(CarpoolEvents::class);
        Assert::assertInstanceOf(CarpoolEvents::class, $events);
        $events->save('spring', 'Spring Days', 'Trois-Rivières', 'America/Toronto', self::day(21, '09:00'), self::day(22, '18:00'));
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

    public function testARideFromTheOfferToTheSeatWithTheKeyboard(): void
    {
        $this->open('driver', '/carpool/spring/rides/new?direction=to_event');
        $this->fill('departs_at', self::day(21, '06:30')->format('Y-m-d\TH:i'));
        $this->type('area', 'Rosemont');
        $this->type('meeting_point', 'In front of the library');
        $this->type('seats', '3');
        $this->type('kilometers', '140');
        $this->press('form button[type=submit]');
        $this->assertFound('Your ride is offered.');

        $this->open('ada', '/carpool/spring');
        $this->press('article a');
        $this->assertSound();
        $this->press('button[value=ask]');
        $this->assertFound('Your request is sent to the driver.');

        $this->open('driver', '/carpool/spring/mine');
        $this->assertSound();
        $this->press('article a');
        $this->press('button[value=accept]');
        $this->assertFound('The passenger has their seats.');
        $this->press('details summary');
        $this->assertSound();
    }

    public function testEveryPageFitsANarrowScreen(): void
    {
        foreach (['ada' => ['', '/waiting', '/mine', '/rides/new'], 'organiser' => ['/team']] as $member => $pages) {
            foreach ($pages as $page) {
                $this->open($member, '/carpool/spring'.$page);
                $this->assertSound();
            }
        }
    }

    private static function day(int $days, string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('today +'.$days.' days '.$time, new DateTimeZone('America/Toronto'));
    }

    /**
     * Opens a page as a member, signed in by HTTP Basic.
     */
    private function open(string $member, string $path): void
    {
        // Chrome keeps the first member it signed in with, whoever the address names next.
        $this->cdp('Network.enable', []);
        $this->cdp('Network.setExtraHTTPHeaders', ['headers' => ['Authorization' => 'Basic '.base64_encode($member.':x')]]);
        $this->browser()->request('GET', 'http://'.self::HOST.':'.self::PORT.$path);
        $this->browser()->waitFor('main');
    }

    private function type(string $field, string $value): void
    {
        $this->browser()->findElement(WebDriverBy::id($field))->sendKeys($value);
    }

    /**
     * A date is typed in the order of the browser's language: its value is set instead.
     */
    private function fill(string $field, string $value): void
    {
        $this->browser()->executeScript('document.getElementById(arguments[0]).value = arguments[1];', [$field, $value]);
    }

    private function press(string $selector): void
    {
        $this->browser()->findElement(WebDriverBy::cssSelector($selector))->sendKeys(WebDriverKeys::ENTER);
        $this->browser()->waitFor('main');
    }

    private function assertFound(string $message): void
    {
        $this->browser()->waitFor('p[role=status]');
        self::assertSame($message, $this->browser()->findElement(WebDriverBy::cssSelector('p[role=status]'))->getText());
        $this->assertSound();
    }

    private function browser(): Client
    {
        if ($this->browser instanceof Client) {
            return $this->browser;
        }

        $options = new ChromeOptions();
        $options->addArguments(['--headless=new', '--window-size='.self::WIDTH.',800', '--disable-gpu', '--no-sandbox']);
        // The pages run no script of their own, and answer in English whatever the language of the system.
        $options->setExperimentalOption('prefs', ['intl.accept_languages' => 'en']);

        try {
            $browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], 'http://'.self::HOST.':'.self::PORT);
            $browser->manage()->window()->setSize(new WebDriverDimension(self::WIDTH, 800));
            $this->browser = $browser;
            $this->runScripts(false);
            // axe-core measures contrast on white when a page leaves its background to the browser: false in dark mode.
            $this->cdp('Emulation.setEmulatedMedia', ['features' => [['name' => 'prefers-color-scheme', 'value' => 'light']]]);
        } catch (Throwable $throwable) {
            $this->browser = null;
            self::markTestSkipped('No Chrome session starts: '.strtok($throwable->getMessage(), "\n"));
        }

        return $browser;
    }

    /**
     * The page fits the screen, and axe-core finds nothing in it.
     */
    private function assertSound(): void
    {
        $widths = $this->browser()->executeScript('return [document.documentElement.scrollWidth, window.innerWidth];');
        self::assertIsArray($widths);
        self::assertLessThanOrEqual($widths[1], $widths[0], 'The page scrolls sideways at 320 pixels.');
        $axe = \dirname(__DIR__, 3).'/ux-kit-bundle/tests/Browser/node_modules/axe-core/axe.min.js';

        if (!is_file($axe)) {
            return;
        }

        // axe-core waits on timers, which a page without JavaScript never fires.
        $this->runScripts(true);
        $this->browser()->executeScript((string) file_get_contents($axe));
        $this->browser()->manage()->timeouts()->setScriptTimeout(30);
        $violations = $this->browser()->executeAsyncScript('const done = arguments[arguments.length - 1]; axe.run(document, {runOnly: {type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]}}).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error]));');
        $this->runScripts(false);
        self::assertSame([], $violations);
    }

    private function runScripts(bool $run): void
    {
        $this->cdp('Emulation.setScriptExecutionDisabled', ['value' => !$run]);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function cdp(string $command, array $parameters): void
    {
        $driver = $this->browser()->getWebDriver();
        self::assertInstanceOf(RemoteWebDriver::class, $driver);
        $driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => $command, 'params' => (object) $parameters]);
    }
}
