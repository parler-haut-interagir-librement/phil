<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\Reputation\Reputation;
use Phil\ReputationBundle\Application\Recognitions;
use Phil\ReputationBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The pages in a headless Chrome: a correction with the keyboard and without JavaScript, and every page 320 pixels wide,
 * in English and in French, where axe-core finds nothing.
 *
 * It needs a chromedriver that drives the installed Chrome, and the axe-core the PHIL UX kit installs in its own
 * tests/Browser with `npm ci`; it is skipped, with the reason, without them.
 */
#[CoversNothing]
final class ReputationBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9234;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9634;

    private static ?WebServerManager $server = null;

    private TestKernel $kernel;

    private ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        if (!is_file(self::axe())) {
            self::markTestSkipped('Run npm ci in the tests/Browser of phil/ux-kit-bundle to install axe-core.');
        }

        $public = __DIR__.'/public';
        self::$server = new WebServerManager($public, self::HOST, self::PORT, $public.'/index.php', env: ['TMPDIR' => sys_get_temp_dir()]);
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
        $this->kernel = new TestKernel('browser', true);
        $this->kernel->boot();
        $this->kernel->resetDatabase();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        $this->browser?->quit();
        $this->browser = null;
    }

    public function testACorrectionWithTheKeyboardAndWithoutJavaScript(): void
    {
        $browser = $this->open('mod', '/members/ada', javascript: false);
        $this->type('#phil-reputation-reason', 'Merged with another answer');
        $this->type('#phil-reputation-points', '1.5'.WebDriverKeys::ENTER);
        $browser->waitFor('[role=alert]');
        self::assertStringStartsWith('Error: ', $browser->getTitle());
        self::assertSame('Merged with another answer', $browser->findElement(WebDriverBy::id('phil-reputation-reason'))->getAttribute('value'));

        $this->type('[role=alert] a', WebDriverKeys::ENTER);
        self::assertSame('phil-reputation-points', $browser->switchTo()->activeElement()->getAttribute('id'));
        $browser->findElement(WebDriverBy::id('phil-reputation-points'))->clear();
        $this->type('#phil-reputation-points', '20'.WebDriverKeys::ENTER);
        $browser->waitFor('ol > li');

        $history = $this->service(Reputation::class)->historyOf('ada');
        self::assertSame([[20, 'Merged with another answer']], array_map(static fn (object $line): array => [$line->points, $line->reason], $history));
    }

    /**
     * No page scrolls sideways at 320 pixels, a window of 1,280 at 400 %, and axe-core finds nothing.
     */
    #[DataProvider('languages')]
    public function testEveryPageIsSound(string $language): void
    {
        $recognitions = $this->service(Recognitions::class);

        foreach (range(1, 5) as $answer) {
            $recognitions->recognize('helpful', 'a-peer-with-a-very-long-identifier-00000001', 'ada', 'answer:'.$answer);
        }

        $recognitions->recognize('accepted', 'bob', 'ada', 'answer:1');
        $recognitions->correct('ada', -5, 'max', "Merged\n".str_repeat('a', 200));
        $recognitions->markNotHelpful('bob', 'ada', 'answer:2');

        foreach ([['ada', '/'], ['mod', '/members/ada'], ['mod', '/members/'.str_repeat('M', 191)], ['mod', '/serial-votes']] as [$name, $path]) {
            // Chrome keeps the first name it signed in with.
            $this->browser?->quit();
            $this->browser = null;
            $browser = $this->open($name, $path, $language);
            self::assertSame($language, $browser->executeScript('return document.documentElement.lang;'));
            $this->assertSound($browser, $path);
        }

        $browser = $this->open('mod', '/members/ada', $language);
        $this->type('#phil-reputation-reason', 'Merged');
        $this->type('#phil-reputation-points', '0'.WebDriverKeys::ENTER);
        $browser->waitFor('[role=alert]');
        $this->assertSound($browser, 'the correction refused');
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
    private function type(string $selector, string $keys): void
    {
        self::assertInstanceOf(Client::class, $this->browser);
        $this->browser->findElement(WebDriverBy::cssSelector($selector))->sendKeys($keys);
    }

    private function open(string $name, string $path, string $language = 'en', bool $javascript = true): Client
    {
        if (!$this->browser instanceof Client) {
            $options = new ChromeOptions();
            $options->addArguments(['--headless=new', '--disable-gpu', '--no-sandbox']);
            // A window of Chrome is 500 pixels wide at least: only an emulated screen is narrower.
            $options->setExperimentalOption('mobileEmulation', ['deviceMetrics' => ['width' => 320, 'height' => 800, 'pixelRatio' => 1.0, 'touch' => false, 'mobile' => false]]);
            $options->setExperimentalOption('prefs', ['intl.accept_languages' => $language] + ($javascript ? [] : ['profile.managed_default_content_settings.javascript' => 2]));

            try {
                $this->browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], 'http://'.self::HOST.':'.self::PORT);
            } catch (Throwable $throwable) {
                self::markTestSkipped('No Chrome session starts: '.strtok($throwable->getMessage(), "\n"));
            }
        }

        $this->browser->request('GET', \sprintf('http://%s:unused@%s:%d/reputation%s', $name, self::HOST, self::PORT, $path));
        self::assertCount(1, $this->browser->findElements(WebDriverBy::cssSelector('main h1')), $this->browser->getTitle());

        return $this->browser;
    }

    private function assertSound(Client $browser, string $page): void
    {
        self::assertSame(320, $browser->executeScript('return window.innerWidth;'));
        self::assertLessThanOrEqual(320, $browser->executeScript('return document.documentElement.scrollWidth;'), $page.' scrolls sideways at 320 pixels.');
        $browser->executeScript((string) file_get_contents(self::axe()));
        $browser->manage()->timeouts()->setScriptTimeout(30);
        $violations = $browser->executeAsyncScript('const done = arguments[arguments.length - 1]; axe.run(document, {runOnly: {type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]}}).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error]));');
        self::assertSame([], $violations, $page);
    }

    private static function axe(): string
    {
        return \dirname(__DIR__, 3).'/ux-kit-bundle/tests/Browser/node_modules/axe-core/axe.min.js';
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $service = $container->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
