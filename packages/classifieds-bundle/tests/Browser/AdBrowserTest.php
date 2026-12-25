<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\ClassifiedsBundle\Application\AdPhotos;
use Phil\ClassifiedsBundle\Application\Ads;
use Phil\ClassifiedsBundle\Tests\Functional\App\TestKernel;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\Images;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The templates in a headless Chrome 320 pixels wide, in English and in French: an ad reached from the list with the
 * keyboard, on pages that fit without a horizontal scroll and in which axe-core finds nothing, when the browser suite of
 * the PHIL UX kit installed it (`npm ci` in the kit's tests/Browser).
 *
 * It needs a chromedriver that drives the installed Chrome; it is skipped, with the reason, when the session cannot
 * start.
 */
#[CoversNothing]
final class AdBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9198;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9598;

    private const int WIDTH = 320;

    private static ?WebServerManager $server = null;

    private ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        // The server's kernel is this one: its SQLite file and its photos are filled here.
        $kernel = new TestKernel('browser', true);
        $kernel->boot();
        $kernel->resetDatabase();

        $ads = $kernel->getContainer()->get(Ads::class);
        $photos = $kernel->getContainer()->get(AdPhotos::class);
        Assert::assertInstanceOf(Ads::class, $ads);
        Assert::assertInstanceOf(AdPhotos::class, $photos);
        $ada = World::member('ada');
        $ads->draft(World::id('ad-1'), $ada, World::content(title: 'Wooden train', category: 'toys', places: ['station', 'library']));
        $path = (string) tempnam(sys_get_temp_dir(), 'phil-classifieds');
        Images::png($path, 1200, 800);
        $photos->add(World::id('ad-1'), $ada, $path, 'The train and its rails');
        unlink($path);
        $ads->submit(World::id('ad-1'), $ada);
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

    #[DataProvider('languages')]
    public function testAnAdFromTheListWithTheKeyboard(string $language): void
    {
        $browser = $this->browser($language);
        $browser->request('GET', '/ads?category=toys');
        self::assertSame($language, $browser->executeScript('return document.documentElement.lang;'));
        $this->assertSound($browser);

        $browser->findElement(WebDriverBy::cssSelector('main > ul a'))->sendKeys(WebDriverKeys::ENTER);
        $browser->waitFor('#classified-title');
        self::assertSame('Wooden train', $browser->findElement(WebDriverBy::id('classified-title'))->getText());
        $this->assertSound($browser);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['en'];

        yield 'French' => ['fr'];
    }

    private function browser(string $language): Client
    {
        $options = new ChromeOptions();
        $options->addArguments(['--headless=new', '--window-size='.self::WIDTH.',800', '--disable-gpu', '--no-sandbox']);
        $options->setExperimentalOption('prefs', ['intl.accept_languages' => $language]);

        try {
            $this->browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], 'http://'.self::HOST.':'.self::PORT);
            $this->browser->manage()->window()->setSize(new WebDriverDimension(self::WIDTH, 800));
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
        self::assertLessThanOrEqual($widths[1], $widths[0], 'The page scrolls sideways at 320 pixels.');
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
