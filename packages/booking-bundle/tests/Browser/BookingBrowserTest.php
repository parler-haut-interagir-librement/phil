<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Browser;

use DateTimeImmutable;
use DateTimeZone;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\BookingBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The booking pages in a headless Chrome 320 pixels wide: an appointment booked, moved and cancelled from the keyboard
 * alone and without a script, on pages that fit and in which axe-core finds nothing, when the browser suite of the PHIL
 * UX kit installed it (`npm ci` in the kit's tests/Browser); and the same page booked in the frame of another site.
 *
 * It needs a chromedriver that drives the installed Chrome; it is skipped, with the reason, when the session cannot
 * start.
 */
#[CoversNothing]
final class BookingBrowserTest extends TestCase
{
    public const string SITE = 'http://localhost:9198';

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9599;

    private const int WIDTH = 320;

    /** @var list<WebServerManager> */
    private static array $servers = [];

    private ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        // The server's kernel is this one: its SQLite file is filled here.
        $kernel = new TestKernel(TestKernel::BROWSER, true);
        $kernel->boot();
        $kernel->resetDatabase();
        $kernel->shutdown();

        $public = __DIR__.'/public';

        // This site, the partner and the stranger of the kernel.
        foreach ([9198, 9199, 9200] as $port) {
            $server = new WebServerManager($public, 'localhost', $port, $public.'/index.php', env: ['TMPDIR' => sys_get_temp_dir()]);
            self::$servers[] = $server;
            $server->start();
        }
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        foreach (self::$servers as $server) {
            $server->quit();
        }

        self::$servers = [];
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->browser?->quit();
        $this->browser = null;
    }

    public function testAnAppointmentWithTheKeyboardAndWithoutAScript(): void
    {
        $this->start(scripts: false);
        $this->open(self::SITE.'/booking/consultation?from='.$this->day(3));
        $this->assertSound();
        $this->press('h3 + ul a');
        $this->assertSound();
        $this->type('input[autocomplete=name]', 'Ada Lovelace');
        $this->type('input[autocomplete=email]', 'ada@example.org');
        $this->press('form button[type=submit]');
        $this->assertStatus('Your appointment is booked');
        $this->assertSound();

        $this->press('a[href$="/move"]');
        $this->assertSound();
        $this->press('button[name=start]');
        $this->assertStatus('Your appointment is booked');

        $this->press('form[action$="/cancel"] button');
        $this->assertStatus('This appointment is cancelled');
        $this->assertSound();
    }

    public function testARefusedFormAndADepositFitTheScreen(): void
    {
        $this->start(scripts: false);
        $this->open(self::SITE.'/booking/coaching?from='.$this->day(5));
        $this->press('h3 + ul a');
        $this->browser()->executeScript('document.querySelector("form").noValidate = true;');
        $this->press('form button[type=submit]');
        $this->browser()->waitFor('form ul li');
        $this->assertSound();
        $this->type('input[autocomplete=name]', 'Ada Lovelace');
        $this->type('input[autocomplete=email]', 'ada@example.org');
        $this->press('form button[type=submit]');
        $this->assertStatus('Your appointment waits for its deposit');
        $this->assertSound();
    }

    public function testThePageIsBookedInTheFrameOfAPartner(): void
    {
        $this->start(scripts: true);
        $this->open(TestKernel::PARTNER.'/');
        $this->waitUntil('document.querySelector("phil-booking iframe") !== null');
        self::assertSame(['Book a consultation', 0], $this->read('[document.querySelector("iframe").title, document.querySelectorAll("phil-booking a").length]'));

        // As tall as its page: the seven days are much longer than the 40 rem it starts with.
        $this->waitUntil('parseInt(document.querySelector("iframe").style.height, 10) > 700');
        $height = $this->read('parseInt(document.querySelector("iframe").style.height, 10)');
        $inner = 0;
        $this->inFrame(function () use (&$inner): void {
            $inner = $this->read('Math.ceil(document.documentElement.getBoundingClientRect().height)');
        });
        self::assertIsNumeric($height);
        self::assertEqualsWithDelta($inner, $height, 1);

        $this->inFrame(function (): void {
            $this->press('h3 + ul a');
            $this->type('input[autocomplete=name]', 'Ada Lovelace');
            $this->type('input[autocomplete=email]', 'ada@example.org');
            $this->press('form button[type=submit]');
            $this->assertStatus('Your appointment is booked');
        });

        // The confirmation is shorter: the frame follows. A height sent by the page itself changes nothing.
        $this->waitUntil('parseInt(document.querySelector("iframe").style.height, 10) < '.$height);
        $this->browser()->executeScript('window.postMessage({type: "phil-booking:height", height: 7}, "*");');
        usleep(300_000);
        self::assertNotSame('7px', $this->read('document.querySelector("iframe").style.height'));
    }

    public function testAStrangerShowsNothing(): void
    {
        $this->start(scripts: true);
        $this->open(TestKernel::STRANGER.'/');
        $this->waitUntil('document.querySelector("phil-booking iframe") !== null');
        usleep(500_000);
        $this->inFrame(function (): void {
            self::assertSame(0, $this->read('document.querySelectorAll("main.phil-booking").length'));
        });
    }

    public function testAnAddressThatIsAScriptIsNeverFramed(): void
    {
        $this->start(scripts: true);
        $this->open(TestKernel::PARTNER.'/script');
        $this->waitUntil('customElements.get("phil-booking") !== undefined');

        self::assertSame(['Partner', 0, 1], $this->read('[document.title, document.querySelectorAll("iframe").length, document.querySelectorAll("phil-booking a").length]'));
    }

    private function day(int $days): string
    {
        return new DateTimeImmutable('+'.$days.' days', new DateTimeZone('America/Toronto'))->format('Y-m-d');
    }

    private function open(string $address): void
    {
        $this->browser()->request('GET', $address);
        $this->browser()->waitFor('main');
    }

    private function type(string $selector, string $value): void
    {
        $this->browser()->waitFor($selector);
        $this->browser()->findElement(WebDriverBy::cssSelector($selector))->sendKeys($value);
    }

    private function press(string $selector): void
    {
        $this->browser()->waitFor($selector);
        $this->browser()->findElement(WebDriverBy::cssSelector($selector))->sendKeys(WebDriverKeys::ENTER);
        $this->browser()->waitFor('main');
    }

    private function assertStatus(string $status): void
    {
        $this->browser()->waitForElementToContain('p[role=status]', $status);
        self::assertSame($status, $this->browser()->findElement(WebDriverBy::cssSelector('p[role=status]'))->getText());
    }

    private function inFrame(callable $work): void
    {
        $this->browser()->switchTo()->frame($this->browser()->findElement(WebDriverBy::cssSelector('iframe')));

        try {
            $work();
        } finally {
            $this->browser()->switchTo()->defaultContent();
        }
    }

    private function read(string $expression): mixed
    {
        return $this->browser()->executeScript('return '.$expression.';');
    }

    private function waitUntil(string $condition): void
    {
        $this->browser()->wait(10)->until(fn (): bool => true === $this->read('Boolean('.$condition.')'), 'Never true: '.$condition);
    }

    private function browser(): Client
    {
        return $this->browser ?? self::fail('The browser is not started.');
    }

    private function start(bool $scripts): void
    {
        $options = new ChromeOptions();
        $options->addArguments(['--headless=new', '--window-size='.self::WIDTH.',800', '--disable-gpu', '--no-sandbox']);
        // The pages answer in English whatever the language of the system.
        $options->setExperimentalOption('prefs', ['intl.accept_languages' => 'en', 'profile.managed_default_content_settings.javascript' => $scripts ? 1 : 2]);

        try {
            $this->browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], self::SITE);
            $this->browser->manage()->window()->setSize(new WebDriverDimension(self::WIDTH, 800));
        } catch (Throwable $throwable) {
            $this->browser = null;
            self::markTestSkipped('No Chrome session starts: '.strtok($throwable->getMessage(), "\n"));
        }
    }

    /**
     * The page fits the screen, and axe-core finds nothing in it.
     */
    private function assertSound(): void
    {
        $widths = $this->read('[document.documentElement.scrollWidth, window.innerWidth]');
        self::assertIsArray($widths);
        self::assertLessThanOrEqual($widths[1], $widths[0], 'The page scrolls sideways at 320 pixels.');
        $axe = \dirname(__DIR__, 3).'/ux-kit-bundle/tests/Browser/node_modules/axe-core/axe.min.js';

        if (!is_file($axe)) {
            return;
        }

        // Without scripts, the page runs no timer either: those axe-core waits for become microtasks.
        $this->browser()->executeScript('window.setTimeout = (work) => { Promise.resolve().then(work); return 0; };');
        $this->browser()->executeScript((string) file_get_contents($axe));
        $this->browser()->manage()->timeouts()->setScriptTimeout(30);
        $violations = $this->browser()->executeAsyncScript('const done = arguments[arguments.length - 1]; axe.run(document, {runOnly: {type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]}}).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error]));');
        self::assertSame([], $violations);
    }
}
