<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Browser;

use DateTimeImmutable;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Application\Feedbacks;
use Phil\SpeakersBundle\Application\SpeakerEvents;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Application\Talks;
use Phil\SpeakersBundle\Application\TalkSlides;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Tests\Functional\App\TestKernel;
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
final class SpeakersBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9234;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9634;

    private static ?WebServerManager $server = null;

    private TestKernel $kernel;

    private ?Client $browser = null;

    private string $ana;

    private string $space;

    private string $talk;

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

        $this->service(SpeakerEvents::class)->save('spring', 'Spring Days', 'UTC', new DateTimeImmutable('-1 day 09:00'), new DateTimeImmutable('+2 days 18:00'), new DateTimeImmutable('+1 day'));
        $this->ana = $this->service(Speakers::class)->create(new SpeakerProfile('Ana Lopes', 'she/her', 'Cartographer', str_repeat('Draws maps by hand. ', 20), [new ProfileLink('Site', 'https://example.org/ana')]))->id;
        $this->service(SpeakerEvents::class)->invite('spring', $this->ana);
        $talks = $this->service(Talks::class);
        $this->talk = $talks->create('spring', 'Maps drawn by hand, from the coast to the city', 'Come', [$this->ana])->id;
        $talks->schedule($this->talk, new Interval(new DateTimeImmutable('-1 day 10:00'), new DateTimeImmutable('-1 day 11:00')), 'Room B');
        $talks->publish($this->talk, true);
        $talks->noteRoom('spring', 'Room B', 'The adapter is at the front desk.');
        $this->service(Speakers::class)->publish($this->ana, true);
        $this->space = '/speakers/space?token='.$this->service(SpeakerLinks::class)->issue('spring', $this->ana)->token;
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
        $browser = $this->open($this->space, javascript: false);
        $this->type('#headline', ' and geographer'.WebDriverKeys::ENTER);
        $browser->wait()->until(WebDriverExpectedCondition::urlContains('saved=profile'));
        self::assertSame('Cartographer and geographer', $this->service(Speakers::class)->get($this->ana)->profile()->headline);

        $browser->findElement(WebDriverBy::id('name'))->clear();
        $this->type('#name', '  '.WebDriverKeys::ENTER);
        $browser->waitFor('[role=alert]');
        self::assertSame('Ana Lopes', $this->service(Speakers::class)->get($this->ana)->name());

        $title = '#talk-'.$this->talk.'-title-field';
        $browser->findElement(WebDriverBy::cssSelector($title))->clear();
        $this->type($title, 'Atlas'.WebDriverKeys::ENTER);
        $browser->wait()->until(WebDriverExpectedCondition::urlContains('saved=talk'));
        self::assertSame('Atlas', $this->service(Talks::class)->get($this->talk)->title());

        $browser = $this->open($this->feedback());
        $this->type('input[name=rating][value="4"]', ' ');
        $this->type('#comment', 'Clear');
        $this->type('form button', WebDriverKeys::ENTER);
        $browser->wait()->until(WebDriverExpectedCondition::urlContains('saved=1'));
        self::assertSame([4, 'Clear'], [$this->service(Feedbacks::class)->of($this->talk, 'zoe')?->rating(), $this->service(Feedbacks::class)->of($this->talk, 'zoe')?->comment()]);
    }

    public function testALinkIsAskedForWithTheKeyboardAndWithoutJavaScriptUntilTheLimit(): void
    {
        $browser = $this->open('/speakers/link', javascript: false);

        for ($sent = 0; $sent < 3; ++$sent) {
            $this->type('#email', 'nobody@example.org'.WebDriverKeys::ENTER);
            $browser->wait()->until(WebDriverExpectedCondition::urlContains('sent=1'));
            self::assertCount(1, $browser->findElements(WebDriverBy::cssSelector('[role=status]')));
            $this->open('/speakers/link', javascript: false);
        }

        $this->type('#email', 'nobody@example.org'.WebDriverKeys::ENTER);
        $browser->waitFor('[role=alert]');
        self::assertStringStartsWith('Too many forms', $browser->findElement(WebDriverBy::cssSelector('[role=alert]'))->getText());
    }

    /**
     * No page scrolls sideways at 320 pixels, a window of 1,280 at 400 %, and axe-core finds nothing.
     */
    #[DataProvider('languages')]
    public function testEveryPageIsSound(string $language): void
    {
        $this->service(TalkSlides::class)->addAddress($this->talk, 'The slides of the maps of the coast', 'https://example.org/deck', SlidesAudience::Everyone);
        $this->service(SpeakerEvents::class)->giveAvailability('spring', $this->ana, new AvailabilityWindows([new Interval(new DateTimeImmutable('-1 day 09:00'), new DateTimeImmutable('-1 day 12:00'))]));
        $this->service(Feedbacks::class)->give($this->talk, 'ben', 4, str_repeat('Clear and lively. ', 20), 'Ben');

        foreach ([$this->space, $this->space.'&saved=profile', '/speakers/space?token=unknown', '/speakers/'.$this->ana, $this->feedback(), $this->feedback().'?saved=1', '/speakers/link', '/speakers/link?sent=1'] as $path) {
            $browser = $this->open($path, $language);
            self::assertSame($language, $browser->executeScript('return document.documentElement.lang;'));
            $this->assertSound($browser, $path);
        }

        self::assertCount(5, $this->open($this->feedback(), $language)->findElements(WebDriverBy::name('rating')));

        foreach ([[$this->space, '#link-url-1', 'nowhere'], [$this->space, '#talk-'.$this->talk.'-url', 'nowhere'], ['/speakers/link', '#email', 'nowhere']] as [$path, $field, $typed]) {
            $browser = $this->open($path, $language);
            // The browser itself refuses what is no address: the server is asked all the same.
            $browser->executeScript('document.querySelectorAll("form").forEach((form) => { form.noValidate = true; });');
            $this->type($field, $typed.WebDriverKeys::ENTER);
            $browser->waitFor('[role=alert]');
            $this->assertSound($browser, $field.' refused');
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['en'];
        yield 'French' => ['fr'];
    }

    private function feedback(): string
    {
        return '/speakers/talks/'.$this->talk.'/feedback';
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

        $this->browser->request('GET', \sprintf('http://%s:%d%s', self::HOST, self::PORT, $path));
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
