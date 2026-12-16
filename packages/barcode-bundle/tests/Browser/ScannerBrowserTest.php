<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The codes and the scanner field in a headless Chrome 375 pixels wide, the width of a small phone: the page fits
 * without a horizontal scroll, axe-core finds nothing on it when the kit's browser suite installed it (`npm ci` in
 * the kit's tests/Browser), and a code typed as a scanner types it is read by the bundle's own Stimulus controller,
 * which needs the Stimulus of that same suite: outside the monorepo, that step is skipped.
 *
 * It needs a chromedriver that drives the installed Chrome; it is skipped, with the reason, when the session cannot
 * start — a chromedriver older than the browser among them.
 */
#[CoversNothing]
final class ScannerBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9193;

    private const int DRIVER_PORT = 9593;

    private const int WIDTH = 375;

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

    public function testThePageFitsASmallPhone(): void
    {
        $this->open();

        self::assertSame('Barcodes', $this->browser()->getTitle());
        $this->assertFits();
        $this->assertAccessible();
    }

    public function testAScanIsReadByTheController(): void
    {
        $this->open();

        if (!$this->stimulusStarted()) {
            self::markTestSkipped("No Stimulus: the kit's browser suite is not installed next to this package.");
        }

        // The application's scanner types `@` first and `~` for the group separator.
        $field = $this->browser()->findElement(WebDriverBy::id('code'));
        $field->sendKeys('@0109506000134352~10LOT7'.WebDriverKeys::ENTER);
        $this->browser()->waitForElementToContain('#code-status', '0109506000134352');

        self::assertSame("0109506000134352\x1D10LOT7", $field->getAttribute('value'));
        self::assertSame('code', $this->browser()->executeScript('return document.activeElement.id;'));
        $this->assertFits();
    }

    private function open(): void
    {
        $this->browser()->request('GET', 'http://'.self::HOST.':'.self::PORT.'/');
    }

    private function stimulusStarted(): bool
    {
        return 'started' === $this->browser()->executeScript('return document.documentElement.dataset.stimulus || "";');
    }

    private function browser(): Client
    {
        if ($this->browser instanceof Client) {
            return $this->browser;
        }

        $options = new ChromeOptions();
        $options->addArguments(['--headless=new', '--window-size='.self::WIDTH.',812', '--disable-gpu', '--no-sandbox']);

        try {
            $this->browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], 'http://'.self::HOST.':'.self::PORT);
            $this->browser->request('GET', 'http://'.self::HOST.':'.self::PORT.'/');
            $this->browser->manage()->window()->setSize(new WebDriverDimension(self::WIDTH, 812));
        } catch (Throwable $throwable) {
            $this->browser = null;
            self::markTestSkipped('No Chrome session starts: '.strtok($throwable->getMessage(), "\n"));
        }

        return $this->browser;
    }

    private function assertFits(): void
    {
        $widths = $this->browser()->executeScript('return [document.documentElement.scrollWidth, window.innerWidth];');
        self::assertIsArray($widths);
        self::assertLessThanOrEqual($widths[1], $widths[0], 'The page scrolls sideways at 375 pixels.');
    }

    private function assertAccessible(): void
    {
        $axe = \dirname(__DIR__, 4).'/../phil/packages/ux-kit-bundle/tests/Browser/node_modules/axe-core/axe.min.js';

        if (!is_file($axe)) {
            return;
        }

        $this->browser()->executeScript((string) file_get_contents($axe));
        $this->browser()->manage()->timeouts()->setScriptTimeout(30);
        $violations = $this->browser()->executeAsyncScript('const done = arguments[arguments.length - 1]; axe.run(document, {runOnly: {type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]}}).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error]));');
        self::assertSame([], $violations);
    }
}
