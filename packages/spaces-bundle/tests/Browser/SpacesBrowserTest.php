<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\GroupsBundle\Application\Groups;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Phil\SpacesBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The pages in a headless Chrome: the whole way with the keyboard and without JavaScript, and every page 320 pixels
 * wide, in English and in French, where axe-core finds nothing.
 *
 * It needs a chromedriver that drives the installed Chrome, and the axe-core the PHIL UX kit installs in its own
 * tests/Browser with `npm ci`; it is skipped, with the reason, without them.
 */
#[CoversNothing]
final class SpacesBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9233;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9633;

    private static ?WebServerManager $server = null;

    private TestKernel $kernel;

    private ?Client $browser = null;

    private SpaceRef $space;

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

        $this->space = new SpaceRef('group', $this->service(Groups::class)->create('ada', 'chess', 'Les échecs de Trois-Rivières et de la Mauricie')->id());
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        $this->browser?->quit();
        $this->browser = null;
    }

    public function testTheWholeWayWithTheKeyboardAndWithoutJavaScript(): void
    {
        $this->service(Spaces::class)->enable($this->space, 'gallery');
        $browser = $this->open('/modules', javascript: false);
        $this->type('#phil-spaces-module-forum button', WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');
        self::assertStringEndsWith('#phil-spaces-module-forum', $browser->getCurrentURL());
        // The keyboard goes on from the module just changed, not from the top of the page.
        $browser->getKeyboard()->sendKeys(WebDriverKeys::TAB);
        self::assertSame('Turn off Forum <i>', $browser->switchTo()->activeElement()->getText());

        $this->type('#phil-spaces-module-forum a', WebDriverKeys::ENTER);
        $browser->waitFor('#phil-spaces-setting-posts_per_page');
        $this->type('#phil-spaces-setting-posts_per_page', '7'.WebDriverKeys::ENTER);
        $browser->waitFor('#phil-spaces-setting-posts_per_page-error');
        self::assertStringContainsString('error', (string) $browser->findElement(WebDriverBy::id('phil-spaces-setting-posts_per_page'))->getAttribute('aria-describedby'));
        $browser->findElement(WebDriverBy::id('phil-spaces-setting-posts_per_page'))->clear();
        $this->type('#phil-spaces-setting-open', ' ');
        $this->type('#phil-spaces-setting-posts_per_page', '50'.WebDriverKeys::ENTER);
        $browser->waitFor('[role=status]');

        $this->type('#phil-spaces-tab-forum button', WebDriverKeys::ENTER);
        $browser->waitFor('#phil-spaces-tabs form[action$=reset]');
        $spaces = $this->service(Spaces::class);
        self::assertSame(['posts_per_page' => 50, 'open' => false], \array_slice($spaces->view($this->space)->settings('forum'), 0, 2));
        self::assertSame(['gallery', 'forum'], array_values(array_intersect($spaces->state($this->space)->tabOrder, ['forum', 'gallery'])));
    }

    /**
     * No page scrolls sideways at 320 pixels, a window of 1,280 at 400 %, and axe-core finds nothing.
     */
    #[DataProvider('languages')]
    public function testEveryPageIsSound(string $language): void
    {
        $spaces = $this->service(Spaces::class);
        $spaces->enable($this->space, 'forum', ['motto' => str_repeat('a', 200)]);

        foreach (['calendar', 'gallery'] as $module) {
            $spaces->enable($this->space, $module);
        }

        $spaces->reorderTabs($this->space, ['gallery']);

        foreach (['/modules', '/modules?done=enabled', '/modules/forum/settings', '/modules/forum/permissions'] as $path) {
            $browser = $this->open($path, $language);
            self::assertSame($language, $browser->executeScript('return document.documentElement.lang;'));
            $this->assertSound($browser, $path);
        }

        $browser = $this->open('/modules/forum/settings', $language);
        $this->type('#phil-spaces-setting-posts_per_page', '7'.WebDriverKeys::ENTER);
        $browser->waitFor('#phil-spaces-setting-posts_per_page-error');
        $this->assertSound($browser, 'the settings refused');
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

    private function open(string $path, string $language = 'en', bool $javascript = true): Client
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

        $this->browser->request('GET', \sprintf('http://ada:unused@%s:%d/spaces/group/%s%s', self::HOST, self::PORT, $this->space->id, $path));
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
