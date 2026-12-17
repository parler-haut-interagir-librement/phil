<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Override;
use Phil\AssessmentBundle\Application\BankAdministration;
use Phil\AssessmentBundle\Tests\Fixtures\Documents;
use Phil\AssessmentBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The pages of an attempt and of the bank in a headless Chrome 375 pixels wide, the width of a small phone, dressed by
 * the stylesheet of the PHIL UX kit: each page fits without a horizontal scroll, and axe-core finds nothing on it when
 * the kit's browser suite installed it (`npm ci` in the kit's tests/Browser).
 *
 * It needs a chromedriver that drives the installed Chrome; it is skipped, with the reason, when the session cannot
 * start — a chromedriver older than the browser among them.
 */
#[CoversNothing]
final class AssessmentBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9195;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9595;

    private const int WIDTH = 375;

    private static ?WebServerManager $server = null;

    private ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        // The server's kernel is this one: its SQLite file is filled here.
        $kernel = new TestKernel('browser', true);
        $kernel->boot();
        $kernel->resetDatabase();

        $administration = $kernel->getContainer()->get(BankAdministration::class);
        Assert::assertInstanceOf(BankAdministration::class, $administration);
        $administration->importDocument(Documents::json());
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

    public function testAnAttemptAndItsResultFitASmallPhone(): void
    {
        $this->open('ada', '/assessment/quiz');
        $this->assertFits();
        $this->assertAccessible();

        $this->browser()->findElement(WebDriverBy::cssSelector('form button[type=submit]'))->click();
        $this->browser()->waitFor('#phil-assessment-form');
        $this->assertFits();
        $this->assertAccessible();

        $this->browser()->findElement(WebDriverBy::cssSelector('#phil-assessment-form button[value=submit]'))->click();
        $this->browser()->waitFor('.phil-assessment__total');
        $this->assertFits();
        $this->assertAccessible();
    }

    public function testTheBankAndItsResultsFitASmallPhone(): void
    {
        $this->open('grace', '/assessment/admin');
        $this->assertFits();
        $this->assertAccessible();

        $this->open('grace', '/assessment/admin/assessment/quiz');
        $this->assertFits();
        $this->assertAccessible();

        $this->open('grace', '/assessment/grading/quiz');
        $this->assertFits();
        $this->assertAccessible();
    }

    /**
     * Opens a page as a person, signed in by HTTP Basic, with the stylesheet of the kit when it is there.
     */
    private function open(string $person, string $path): void
    {
        $this->browser()->request('GET', 'http://'.$person.':x@'.self::HOST.':'.self::PORT.$path);
        $this->browser()->waitFor('main');
        $stylesheet = \dirname(__DIR__, 4).'/../phil/packages/ux-kit-bundle/tests/Browser/resources/page.css';

        if (is_file($stylesheet)) {
            $this->browser()->executeScript('const style = document.createElement("style"); style.textContent = arguments[0]; document.head.append(style);', [(string) file_get_contents($stylesheet)]);
        }
    }

    private function browser(): Client
    {
        if ($this->browser instanceof Client) {
            return $this->browser;
        }

        $options = new ChromeOptions();
        $options->addArguments(['--headless=new', '--window-size='.self::WIDTH.',812', '--disable-gpu', '--no-sandbox']);
        // The pages answer in the language the browser asks for: English, whatever the language of the system.
        $options->setExperimentalOption('prefs', ['intl.accept_languages' => 'en']);

        try {
            $this->browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], 'http://'.self::HOST.':'.self::PORT);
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
