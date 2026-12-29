<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Browser;

use Doctrine\ORM\EntityManagerInterface;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Tests\Functional\App\TestKernel;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The calendar in a headless Chrome: an item dragged to another day, the whole way with the keyboard and without
 * JavaScript, and every page 320 pixels wide, in English and in French, where axe-core finds nothing.
 *
 * It needs a chromedriver that drives the installed Chrome, and the packages the PHIL UX kit installs in its own
 * tests/Browser with `npm ci`; it is skipped, with the reason, without them.
 */
#[CoversNothing]
final class EditorialCalendarBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9231;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9631;

    private static ?WebServerManager $server = null;

    private TestKernel $kernel;

    private ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        foreach (['axe-core/axe.min.js', '@hotwired/stimulus/dist/stimulus.js'] as $package) {
            if (!is_file(self::package($package))) {
                self::markTestSkipped('Run npm ci in the tests/Browser of phil/ux-kit-bundle to install Stimulus and axe-core.');
            }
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

    public function testAnItemIsDraggedToAnotherDay(): void
    {
        $id = $this->plan('Dragged', '2026-05-07 13:00');
        $this->plan('Of bob', '2026-05-07 13:00', 'bob');
        $browser = $this->open('?view=week&date=2026-05-07&author=ada', width: 1280);
        self::assertCount(1, $browser->findElements(WebDriverBy::cssSelector('[draggable=true]')));

        // To its own day, then out of the calendar: nothing is sent.
        foreach (['[data-day="2026-05-07"] h3', 'h1'] as $nowhere) {
            $this->drag($nowhere);
            self::assertSame(1, $this->revision($id));
            self::assertCount(0, $browser->findElements(WebDriverBy::cssSelector('.phil-editorial__day--over')));
        }

        $this->drag('[data-day="2026-05-09"] h3');
        $browser->waitFor('[role=status]');
        self::assertCount(1, $browser->findElements(WebDriverBy::cssSelector(\sprintf('[data-day="2026-05-09"] [data-item="%s"]', $id))));
        self::assertStringContainsString('author=ada', $browser->getCurrentURL(), 'the filter stays');
        self::assertSame('2026-05-09 13:00', $this->item($id)?->item()->publishAt?->format('Y-m-d H:i'));
    }

    public function testAnItemMovedInTheMeantimeStays(): void
    {
        $id = $this->plan('Dragged', '2026-05-07 13:00');
        $browser = $this->open('?view=week&date=2026-05-07', width: 1280);
        $this->service(EditorialPlanner::class)->edit($id, 1, World::input('Changed', at: '2026-05-08 13:00'));
        $this->drag('[data-day="2026-05-09"] h3');
        $browser->waitFor('[role=alert]');
        self::assertCount(1, $browser->findElements(WebDriverBy::cssSelector('[data-day="2026-05-08"] [data-item]')));
    }

    public function testTheWholeWayWithTheKeyboardAndWithoutJavaScript(): void
    {
        $browser = $this->open('/items/new', javascript: false);
        $this->type('#item-title', 'My article');
        $this->type('#item-content', 'article:two'.WebDriverKeys::ENTER);
        $browser->waitFor('button[value=drafting]');

        foreach (['drafting' => 'ready', 'ready' => 'scheduled'] as $state => $next) {
            $this->type('button[value='.$state.']', WebDriverKeys::ENTER);
            $browser->waitFor('button[value='.$next.']');
        }

        $this->type('button[value=published]', WebDriverKeys::ENTER);
        // A published item can only be withdrawn: the page is the next one, however fast it came.
        $browser->waitFor('form:not(:has(button[value=published])) button[value=withdrawn]');
        self::assertSame([ItemState::Published], array_map(static fn (EditorialItem $item): ItemState => $item->state(), $this->service(CalendarRepository::class)->ofAuthor(new AuthorId('ada'), 10)));
    }

    /**
     * No page scrolls sideways at 320 pixels, a window of 1,280 at 400 %, and axe-core finds nothing.
     */
    #[DataProvider('languages')]
    public function testEveryPageIsSound(string $language): void
    {
        $id = $this->plan('Un titre avec anticonstitutionnellement-long-mot-sans-espace', '2026-05-07 13:00', state: ItemState::Scheduled);
        $late = $this->plan('Late', '2026-05-05 13:00', state: ItemState::Ready);
        $batch = $this->service(EditorialPlanner::class)->startBatch('Batch', World::at('2026-05-08 13:00'), $late, $this->revision($late));
        $this->plan('Unplaced', null);

        foreach (['', '?view=week', '?view=day&date=2026-05-07', '/unplaced', '/items/new', '/items/'.$id, '/items/'.$late, '/batches', '/batches/'.$batch, '/feed'] as $path) {
            $browser = $this->open($path, $language);
            self::assertSame($language, $browser->executeScript('return document.documentElement.lang;'));
            $this->assertSound($browser, $path);
        }

        $browser = $this->open('/feed', $language);
        $this->type('button[value=issue]', WebDriverKeys::ENTER);
        $browser->waitFor('#feed-address');
        $this->assertSound($browser, 'the address');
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
     * The first of a month falls under its day of the week, whichever it is.
     */
    public function testTheMonthStartsInItsColumn(): void
    {
        // From Monday, the first day of the week by default.
        foreach (['2026-06', '2026-09', '2026-04', '2026-10', '2026-05', '2026-08', '2026-11'] as $column => $month) {
            $browser = $this->open('?date='.$month.'-01', width: 1280);
            self::assertSame($column, $browser->executeScript('const [days, first] = [document.querySelector(".phil-editorial__days"), document.querySelector("[data-day]")].map((one) => one.getBoundingClientRect()); return Math.round((first.left - days.left) / (days.width / 7));'), $month);
        }
    }

    /**
     * The events of a drag, in their order: WebDriver moves the pointer, which starts no drag of the system in a headless
     * Chrome. As in the browser, nothing is dropped where the page did not accept it.
     */
    private function drag(string $target): void
    {
        $this->browser?->executeScript(<<<'JS'
            const from = document.querySelector('[draggable=true]');
            const to = document.querySelector(arguments[0]);
            const dataTransfer = new DataTransfer();
            const send = (on, type) => on.dispatchEvent(new DragEvent(type, { bubbles: true, cancelable: true, dataTransfer }));
            send(from, 'dragstart');
            if (!send(to, 'dragover')) {
                send(to, 'drop');
            }
            send(from, 'dragend');
            JS, [$target]);
    }

    /**
     * Sends keys to an element the Tab key reaches.
     */
    private function type(string $selector, string $keys): void
    {
        self::assertInstanceOf(Client::class, $this->browser);
        $this->browser->findElement(WebDriverBy::cssSelector($selector))->sendKeys($keys);
    }

    private function open(string $path, string $language = 'en', int $width = 320, bool $javascript = true): Client
    {
        if (!$this->browser instanceof Client) {
            $options = new ChromeOptions();
            $options->addArguments(['--headless=new', '--disable-gpu', '--no-sandbox']);
            $options->addArguments(['--window-size='.$width.',900']);

            // A window of Chrome is 500 pixels wide at least: only an emulated screen is narrower.
            if ($width < 500) {
                $options->setExperimentalOption('mobileEmulation', ['deviceMetrics' => ['width' => $width, 'height' => 800, 'pixelRatio' => 1.0, 'touch' => false, 'mobile' => false]]);
            }

            $options->setExperimentalOption('prefs', ['intl.accept_languages' => $language] + ($javascript ? [] : ['profile.managed_default_content_settings.javascript' => 2]));

            try {
                $this->browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], 'http://'.self::HOST.':'.self::PORT);
            } catch (Throwable $throwable) {
                self::markTestSkipped('No Chrome session starts: '.strtok($throwable->getMessage(), "\n"));
            }
        }

        $this->browser->request('GET', \sprintf('http://ada:unused@%s:%d/calendar%s', self::HOST, self::PORT, str_starts_with($path, '/') ? $path : '/'.$path));

        if ($javascript) {
            $this->browser->waitFor('html[data-started]');
        }

        self::assertCount(1, $this->browser->findElements(WebDriverBy::cssSelector('.phil-editorial')), $this->browser->getTitle());

        return $this->browser;
    }

    private function assertSound(Client $browser, string $page): void
    {
        self::assertSame(320, $browser->executeScript('return window.innerWidth;'));
        self::assertLessThanOrEqual(320, $browser->executeScript('return document.documentElement.scrollWidth;'), $page.' scrolls sideways at 320 pixels.');
        $browser->executeScript((string) file_get_contents(self::package('axe-core/axe.min.js')));
        $browser->manage()->timeouts()->setScriptTimeout(30);
        $violations = $browser->executeAsyncScript('const done = arguments[arguments.length - 1]; axe.run(document, {runOnly: {type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]}}).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error]));');
        self::assertSame([], $violations, $page);
    }

    private static function package(string $file): string
    {
        return \dirname(__DIR__, 3).'/ux-kit-bundle/tests/Browser/node_modules/'.$file;
    }

    private function plan(string $title, ?string $at, string $author = 'ada', ItemState $state = ItemState::Idea): string
    {
        $planner = $this->service(EditorialPlanner::class);
        $id = $planner->plan(World::input($title, 'article:'.bin2hex(random_bytes(4)), $at, author: $author))->id;

        foreach (match ($state) {
            ItemState::Ready => [ItemState::Drafting, ItemState::Ready],
            ItemState::Scheduled => [ItemState::Drafting, ItemState::Ready, ItemState::Scheduled],
            default => [],
        } as $next) {
            $planner->moveTo($id, $this->revision($id), $next);
        }

        return $id;
    }

    private function revision(string $id): int
    {
        return $this->item($id)?->revision() ?? 0;
    }

    /**
     * The item as the server left it.
     */
    private function item(string $id): ?EditorialItem
    {
        $this->service(EntityManagerInterface::class)->clear();

        return $this->service(CalendarRepository::class)->item($id);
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
