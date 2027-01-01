<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Cookie;
use Facebook\WebDriver\Interactions\WebDriverActions;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverElement;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\LivePreviewBundle\Tests\Functional\App\TestKernel;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\Words;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The panel in a headless Chrome, with Turbo itself: the page replaced in place, the way back to the fields, what a
 * page may not do, the window of its own, and what the panel says when a preview cannot be seen.
 *
 * It needs a chromedriver that drives the installed Chrome, the Turbo `npm ci` installs in this directory — or another
 * build of it as a module, named by `PHIL_TURBO_JS` —, and the Stimulus and axe-core the PHIL UX kit installs in its own
 * tests/Browser the same way; it is skipped, with the reason, without them.
 */
#[CoversNothing]
final class LivePreviewBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9246;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9646;

    private const string FRAME = 'document.querySelector(".phil-live-preview__frame")';

    private const string FRAME_PATH = '/admin/_preview/frame';

    private const string EDIT_PATH = '/admin/articles/1';

    private static ?WebServerManager $server = null;

    private static ?Client $chrome = null;

    /** @var array<string, string> */
    private static array $words;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        $named = (string) getenv('PHIL_TURBO_JS');
        $turbo = realpath('' === $named ? __DIR__.'/node_modules/@hotwired/turbo/dist/turbo.es2017-esm.js' : $named);

        if (false === $turbo || !is_file($turbo)) {
            self::markTestSkipped('' === $named ? 'Run npm ci in tests/Browser to install Turbo.' : 'PHIL_TURBO_JS names no build of Turbo.');
        }

        $modules = self::modules();

        if (!is_file($modules.'/axe-core/axe.min.js') || !is_file($modules.'/@hotwired/stimulus/dist/stimulus.js')) {
            self::markTestSkipped('Run npm ci in the tests/Browser of phil/ux-kit-bundle to install Stimulus and axe-core.');
        }

        self::$words = Words::of('en');
        $public = __DIR__.'/public';
        self::$server = new WebServerManager($public, self::HOST, self::PORT, $public.'/index.php', env: [
            'TMPDIR' => sys_get_temp_dir(),
            'PHIL_TURBO_JS' => $turbo,
            'PHIL_STIMULUS_JS' => $modules.'/@hotwired/stimulus/dist/stimulus.js',
        ]);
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
        // The server's kernel is this one: its SQLite file is filled here.
        $kernel = new TestKernel('browser', false);
        $kernel->boot();
        $kernel->resetDatabase();
        $kernel->shutdown();
        $this->chrome()->manage()->deleteAllCookies();
        $this->signIn();
    }

    #[Override]
    protected function tearDown(): void
    {
        $handles = $this->handles();

        foreach (\array_slice($handles, 1) as $handle) {
            $this->chrome()->switchTo()->window($handle);
            $this->chrome()->close();
        }

        $this->chrome()->switchTo()->window($handles[0]);
    }

    public function testTypingReplacesThePageInPlace(): void
    {
        $this->edit();
        self::assertSame('A saved title', $this->shown('h1'));
        $this->read(self::FRAME.'.contentWindow.scrollTo(0, 700)');
        $this->read('void ('.self::FRAME.'.contentDocument.querySelector("h1").kept = true)');

        $this->type('article_title', ' and more');
        $this->waitForTitle('A saved title and more');

        self::assertSame(700, $this->read('Math.round('.self::FRAME.'.contentWindow.scrollY)'));
        self::assertTrue($this->read(self::FRAME.'.contentDocument.querySelector("h1").kept'), 'The element was replaced, not morphed.');
        self::assertTrue($this->read(self::FRAME.'.contentDocument.documentElement.hasAttribute("data-phil-live-preview-frame")'));
        self::assertSame('en', $this->read(self::FRAME.'.contentDocument.documentElement.lang'));
        self::assertSame('article', $this->read(self::FRAME.'.contentDocument.body.className'));
        self::assertSame('article_title', $this->read('document.activeElement.id'), 'The preview took the focus from the form.');
    }

    public function testTheHeadKeepsWhatDidNotChange(): void
    {
        $this->edit();

        self::assertSame(['a:kept', 'b:kept', 'c:new', 'A title'], $this->async(<<<'JS'
            const { writePage } = await import('/assets/bundle/lib/document.js');
            const { morphChildren } = await import('@hotwired/turbo');
            const doc = document.implementation.createHTMLDocument('');
            const css = (name) => `<style title="${name}"></style>`;
            writePage(doc, `<title>Old</title>${css('a')}${css('gone')}${css('b')}`, morphChildren);
            for (const style of doc.querySelectorAll('style')) { style.kept = true; }
            writePage(doc, `<title>A title</title>${css('a')}${css('b')}${css('c')}`, morphChildren);
            return [...[...doc.head.querySelectorAll('style')].map((style) => `${style.title}:${style.kept ? 'kept' : 'new'}`), doc.title];
            JS));
    }

    public function testTheOlderAnswerNeverReplacesTheNewerOne(): void
    {
        $this->edit();
        $this->read('void (() => { const ask = window.fetch; let calls = 0; window.fetch = async (...given) => { const late = 1 === ++calls; const answer = await ask(...given); if (late) { await new Promise((resolve) => setTimeout(resolve, 1500)); } return answer; }; })()');

        $this->type('article_title', '1');
        usleep(600_000);
        $this->type('article_title', '2');
        $this->waitForTitle('A saved title12');
        usleep(1_700_000);
        self::assertSame('A saved title12', $this->shown('h1'));
        self::assertNull($this->read('document.querySelector(".phil-live-preview__stage").getAttribute("aria-busy")'));
    }

    public function testAClickLeadsToTheField(): void
    {
        $this->edit(body: '<p>Text <a href="/login">link</a></p>');
        $this->element('#article_tags_0')->click();
        $this->waitUntil('"dice" === '.self::FRAME.'.contentDocument.querySelector("[data-preview-field=\'article[tags]\']").textContent');

        foreach (['h1' => 'article_title', 'a' => 'article_body', '[data-preview-field="article[tags]"]' => 'article_tags_0', '[data-preview-field="article[date]"]' => 'article_date_month'] as $clicked => $focused) {
            $this->read('document.activeElement.blur()');
            $this->inFrame(fn () => $this->element($clicked)->click());
            self::assertSame($focused, $this->read('document.activeElement.id'), $clicked);
        }

        $this->inFrame(function (): void {
            new WebDriverActions($this->driver())->moveToElement($this->element('a'))->perform();
            $this->read('document.querySelector("a").focus()');
            $this->element('a')->sendKeys(WebDriverKeys::ENTER);
            $this->read('document.querySelector("a").dispatchEvent(new MouseEvent("auxclick", {button: 1, bubbles: true, cancelable: true}))');
        });
        $this->waitUntil('"article_body" === document.activeElement.id');
        self::assertStringEndsWith(self::FRAME_PATH, $this->text(self::FRAME.'.contentWindow.location.href'));
        self::assertCount(1, $this->handles());
        self::assertStringEndsWith(self::EDIT_PATH, $this->text('location.href'));
    }

    public function testAButtonOfThePanelLeadsToTheFieldWithoutAMouse(): void
    {
        $this->edit();
        $this->element('.phil-live-preview__fields summary')->sendKeys(WebDriverKeys::ENTER);
        $this->waitUntil('document.querySelector(".phil-live-preview__fields").open');
        self::assertSame(['Title', 'Body', 'Tags', 'Date'], $this->read('[...document.querySelectorAll(".phil-live-preview__fields button")].map((button) => button.textContent)'));

        $this->element('.phil-live-preview__fields button[data-field="article[body]"]')->sendKeys(WebDriverKeys::ENTER);
        self::assertSame('article_body', $this->read('document.activeElement.id'));
    }

    /**
     * Neither the page nor the code of the page of the form acts for what someone typed.
     */
    #[DataProvider('scripts')]
    public function testNothingOfThePageRuns(string $html): void
    {
        $this->edit('?turbo');
        $this->read('window.here = true');
        $this->fill('article_body', $html.'<p id="end" @click="hacked" :class="x">The end</p>');
        $this->waitUntil('"The end" === '.self::FRAME.'.contentDocument.querySelector("#end")?.textContent');
        $this->read(self::FRAME.'.contentDocument.querySelectorAll("a, button, summary").forEach((one) => one.click())');
        usleep(500_000);

        self::assertNull($this->read('window.hacked ?? '.self::FRAME.'.contentWindow.hacked ?? null'));
        self::assertTrue($this->read('window.here'), 'The page of the form was loaded again.');
        self::assertStringEndsWith(self::FRAME_PATH, $this->text(self::FRAME.'.contentWindow.location.href'));
        self::assertSame($html.'<p id="end" @click="hacked" :class="x">The end</p>', $this->read('document.getElementById("article_body").value'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function scripts(): iterable
    {
        $run = 'top.hacked = parent.hacked = window.hacked = 1';
        yield 'a script' => ['<script>'.$run.'</script>'];
        yield 'an event attribute' => ['<button onclick="'.$run.'">Go</button><details open ontoggle="'.$run.'"><summary>More</summary></details>'];
        yield 'an image in error' => ['<img src="/no-such-image" onerror="'.$run.'">'];
        yield 'a drawing' => ['<svg onload="'.$run.'"><script>'.$run.'</script></svg>'];
        yield 'an address' => ['<a href="javascript:'.$run.'">Go</a>'];
        yield 'a frame' => ['<iframe srcdoc="&lt;script&gt;'.$run.'&lt;/script&gt;"></iframe><iframe src="javascript:'.$run.'"></iframe>'];
        yield 'a refresh' => ['<meta http-equiv="refresh" content="0;url=/login">'];
        yield 'a stream of Turbo' => ['<turbo-stream action="refresh"></turbo-stream><turbo-stream action="remove" target="article-form"><template></template></turbo-stream>'];
    }

    public function testAFrameOfTurboShowsWhatTheServerWrote(): void
    {
        $this->edit('?turbo', '<turbo-frame id="more" src="/login">Kept</turbo-frame>');
        usleep(500_000);

        self::assertSame('Kept', $this->shown('turbo-frame'));
    }

    public function testAnAttributeOfAlpineOnTheBodyDoesNotLoseThePreview(): void
    {
        $this->edit();

        self::assertSame(['Text', false], $this->async(<<<'JS'
            const { writePage } = await import('/assets/bundle/lib/document.js');
            const { morphChildren } = await import('@hotwired/turbo');
            const doc = document.querySelector('.phil-live-preview__frame').contentDocument;
            writePage(doc, '<body @click="open = true" x-data="{}"><p>Text</p>', morphChildren);
            return [doc.querySelector('p').textContent, doc.body.hasAttribute('@click')];
            JS));
    }

    public function testAnotherModeAndASize(): void
    {
        $this->edit();
        $this->read('(() => { const select = document.querySelector(".phil-live-preview select"); select.selectedIndex = 1; select.dispatchEvent(new Event("change", {bubbles: true})); })()');
        $this->waitUntil('"card" === '.self::FRAME.'.contentDocument.body.className');
        self::assertTrue($this->read('document.querySelector(".phil-live-preview__checks").hidden'));
        self::assertSame('', $this->message());

        $this->button('Phone')->click();
        // The style sheet of the kit ends every transition at the next frame.
        $this->waitUntil('390 === '.self::FRAME.'.clientWidth && 844 === '.self::FRAME.'.clientHeight');
        self::assertSame(['Phone'], $this->read('[...document.querySelectorAll(".phil-live-preview [aria-pressed=true]")].map((button) => button.textContent.trim())'));
        $this->button('Full width')->click();
        $this->waitUntil('390 !== '.self::FRAME.'.clientWidth');
    }

    public function testAWindowOfItsOwn(): void
    {
        $this->edit();
        $this->read('void (() => { const { open } = window; window.open = (...given) => { window.asked = given[2]; return open(...given); }; })()');
        $this->button('Phone')->click();
        $this->button('Open in a window')->click();
        self::assertSame($this->word('message.detached'), $this->message());
        self::assertSame('Bring back here', $this->read('document.activeElement.textContent.trim()'));
        [$form, $window] = $this->windows(2);

        $this->chrome()->switchTo()->window($window);
        $this->waitUntil('"A saved title" === document.querySelector("h1")?.textContent');
        $this->chrome()->switchTo()->window($form);
        self::assertSame('popup,width=390,height=844', $this->read('window.asked'));
        // Headless Chrome opens every window at one size: only a change of size is seen.
        $this->button('Phone')->click();
        $this->chrome()->switchTo()->window($window);
        $this->waitUntil('390 === window.innerWidth');
        $this->chrome()->switchTo()->window($form);
        $this->type('article_title', '!');
        $this->chrome()->switchTo()->window($window);
        $this->waitUntil('"A saved title!" === document.querySelector("h1").textContent');
        // Loaded again by the person, it is written again.
        $this->read('location.reload()');
        $this->waitUntil('"A saved title!" === document.querySelector("h1")?.textContent');

        $this->chrome()->close();
        $this->chrome()->switchTo()->window($form);
        $this->waitUntil('!document.querySelector(".phil-live-preview__stage").hidden');
        $this->waitForTitle('A saved title!');
        self::assertSame('', $this->message());
    }

    public function testTheWindowClosesWithThePanel(): void
    {
        $this->edit();
        $this->button('Open in a window')->click();
        $this->windows(2);
        $this->button('Bring back here')->click();
        $this->windows(1);
        self::assertSame('Open in a window', $this->read('document.activeElement.textContent.trim()'));

        $this->button('Open in a window')->click();
        $this->windows(2);
        $this->read('location.reload()');
        $this->windows(1);
    }

    /**
     * A page of another site embedded in the preview may lead its window elsewhere after a click, which the panel does not
     * receive: from there, nothing reaches the page of the form.
     */
    public function testTheWindowHasNoLinkToThePageOfTheForm(): void
    {
        $this->edit(body: '<iframe src="http://elsewhere.localhost:'.self::PORT.'/elsewhere"></iframe>');
        $this->button('Open in a window')->click();
        [$form, $window] = $this->windows(2);
        $this->chrome()->switchTo()->window($window);
        $this->waitUntil('null !== document.querySelector("iframe")');

        $this->chrome()->switchTo()->frame($this->element('iframe'));
        $this->element('button')->click();
        $this->chrome()->switchTo()->window($form);
        usleep(1_500_000);

        self::assertStringEndsWith(self::EDIT_PATH, $this->text('location.href'));
        $this->type('article_title', '!');
        $this->button('Bring back here')->click();
        $this->waitForTitle('A saved title!');
    }

    public function testAWindowTheBrowserBlocks(): void
    {
        $this->edit();
        $this->read('window.open = () => null');
        $this->button('Open in a window')->click();

        self::assertSame($this->word('message.blocked'), $this->message());
        self::assertFalse($this->read('document.querySelector(".phil-live-preview__stage").hidden'));
    }

    /**
     * A page isolated from the windows it opens reaches one that sends the same header.
     */
    public function testTheWindowOfAnIsolatedPage(): void
    {
        $isolated = ['Cross-Origin-Opener-Policy' => 'same-origin'];
        $this->headers([self::EDIT_PATH => $isolated, self::FRAME_PATH => $isolated]);
        $this->edit();
        $this->button('Open in a window')->click();
        $this->chrome()->switchTo()->window($this->windows(2)[1]);

        $this->waitUntil('"A saved title" === document.querySelector("h1")?.textContent');
    }

    /**
     * @param array<string, array<string, string>> $headers
     */
    #[DataProvider('blocked')]
    public function testAFrameTheBrowserRefuses(array $headers): void
    {
        $this->headers($headers);
        $this->open(self::EDIT_PATH);
        $this->waitForStatus('message.framing');

        // Asked once by the page, once by the diagnosis, and once more in case it was a session opened again: no loop.
        $asked = 'performance.getEntriesByType("resource").filter((entry) => entry.name.endsWith("/frame")).length';
        $loads = $this->read($asked);
        self::assertIsInt($loads);
        usleep(1_000_000);
        self::assertSame($loads, $this->read($asked));
        self::assertLessThanOrEqual(5, $loads);
    }

    /**
     * Firefox leaves such a frame empty, without an error nor an event: so does this one.
     */
    public function testAFrameThatStaysEmpty(): void
    {
        $this->edit();
        $this->read(self::FRAME.'.removeAttribute("src")');
        $this->waitUntil('"about:blank" === '.self::FRAME.'.contentDocument.URL');
        $this->type('article_title', '!');
        $this->waitForStatus('message.framing');

        $this->read('void ('.self::FRAME.'.src = "'.self::FRAME_PATH.'")');
        $this->waitForTitle('A saved title!');
        self::assertNotSame($this->word('message.framing'), $this->message());
    }

    /**
     * @return iterable<string, array{array<string, array<string, string>>}>
     */
    public static function blocked(): iterable
    {
        // The policy of the frame wins over `X-Frame-Options` where it has `frame-ancestors`: a server replaces both.
        yield 'X-Frame-Options' => [[self::FRAME_PATH => ['X-Frame-Options' => 'DENY', 'Content-Security-Policy' => "script-src 'none'"]]];
        yield 'frame-ancestors' => [[self::FRAME_PATH => ['Content-Security-Policy' => "frame-ancestors 'none'"]]];
        yield 'frame-src' => [[self::EDIT_PATH => ['Content-Security-Policy' => "frame-src 'none'"]]];
    }

    public function testASessionThatEndsThenOpensAgain(): void
    {
        $this->edit();
        $this->chrome()->manage()->deleteAllCookies();
        $this->type('article_title', '1');
        $this->waitForStatus('message.session');
        self::assertSame('A saved title', $this->shown('h1'), 'The last preview is kept.');

        // The frame loads the sign-in page.
        $this->read('void ('.self::FRAME.'.src = "'.self::FRAME_PATH.'")');
        $this->waitUntil('"Signing in" === '.self::FRAME.'.contentDocument?.title');
        $this->type('article_title', '2');
        usleep(1_000_000);
        self::assertSame($this->word('message.session'), $this->message());

        $form = $this->chrome()->getWindowHandle();
        $this->driver()->switchTo()->newWindow();
        $this->signIn();
        self::assertStringEndsWith(self::EDIT_PATH, $this->text('location.href'), 'The sign-in led to the empty frame.');
        $this->chrome()->close();
        $this->chrome()->switchTo()->window($form);

        $this->type('article_title', '3');
        $this->waitForTitle('A saved title123');
        $this->waitUntil(json_encode($this->word('message.session'), \JSON_THROW_ON_ERROR).' !== document.querySelector(".phil-live-preview__status").textContent');
    }

    public function testAContentThatIsGoneAndAnErrorOfTheServer(): void
    {
        $this->edit();

        foreach ([404 => 'gone', 413 => 'tooLarge', 500 => 'failed'] as $status => $message) {
            $this->read('window.fetch = async () => new Response("SQLSTATE at /srv/app", {status: '.$status.'})');
            $this->type('article_title', '.');
            $this->waitForStatus('message.'.$message);
        }

        self::assertSame('A saved title', $this->shown('h1'));
    }

    /**
     * A screen reader says a message again when its text is written again.
     */
    public function testTheSameMessageIsNotSaidAgain(): void
    {
        $this->edit(body: '<img src="data:,">');
        $said = $this->message();
        self::assertNotSame('', $said);
        $this->element('.phil-live-preview__checks summary')->click();
        $this->read('void (() => { window.said = 0; new MutationObserver(() => { window.said += 1; }).observe(document.querySelector(".phil-live-preview__status"), {childList: true, characterData: true, subtree: true}); document.querySelector(".phil-live-preview__checks li").kept = true; })()');
        $this->type('article_title', ' and more');
        $this->waitForTitle('A saved title and more');

        self::assertSame([$said, 0, true], [$this->message(), $this->read('window.said'), $this->read('document.querySelector(".phil-live-preview__checks li").kept')]);
    }

    public function testTheNavigationOfTurboStaysAsTheApplicationHasIt(): void
    {
        $drive = "return (await import('@hotwired/turbo')).config.drive.enabled;";
        $this->edit();
        self::assertFalse($this->async($drive));
        $this->edit('?turbo');
        self::assertTrue($this->async($drive));
    }

    /**
     * @param list<array{name: string, value: string}> $features
     */
    #[DataProvider('appearances')]
    public function testThePanelPassesAxe(array $features, string $language): void
    {
        $this->edit(body: '<img src="data:,">', language: $language);
        $this->emulate('setEmulatedMedia', ['features' => $features]);
        $this->read('document.querySelectorAll(".phil-live-preview details").forEach((one) => { one.open = true; })');
        $this->chrome()->executeScript((string) file_get_contents(self::modules().'/axe-core/axe.min.js'));

        self::assertSame([], $this->async('const { violations } = await axe.run(document.querySelector(".phil-live-preview"), {iframes: false, runOnly: {type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]}}); return violations.map((one) => one.id + ": " + one.nodes.map((node) => node.target.join(" ")).join(", "));'));
        self::assertSame($language, $this->read('document.documentElement.lang'));
        $this->emulate('setEmulatedMedia', ['features' => []]);
    }

    /**
     * @return iterable<string, array{list<array{name: string, value: string}>, string}>
     */
    public static function appearances(): iterable
    {
        yield 'light' => [[['name' => 'prefers-color-scheme', 'value' => 'light']], 'en'];
        yield 'dark, in French' => [[['name' => 'prefers-color-scheme', 'value' => 'dark']], 'fr'];
        yield 'forced colors' => [[['name' => 'forced-colors', 'value' => 'active']], 'en'];
    }

    /**
     * A window of 1,280 at 400 %: the sizes scroll in the panel, never the page.
     */
    public function testANarrowPage(): void
    {
        $this->emulate('setDeviceMetricsOverride', ['width' => 320, 'height' => 800, 'deviceScaleFactor' => 1, 'mobile' => false]);
        $this->edit(body: '<img alt="" src="/'.str_repeat('a', 300).'"><img src="/'.str_repeat('a', 300).'">');
        $this->read('document.querySelectorAll(".phil-live-preview details").forEach((one) => { one.open = true; })');
        $this->button('Desktop')->click();
        $width = $this->read('document.documentElement.scrollWidth');
        $this->emulate('clearDeviceMetricsOverride', ['x' => 0]);

        self::assertLessThanOrEqual(320, $width);
    }

    private static function modules(): string
    {
        return \dirname(__DIR__, 3).'/ux-kit-bundle/tests/Browser/node_modules';
    }

    private function chrome(): Client
    {
        if (!self::$chrome instanceof Client) {
            $options = new ChromeOptions();
            $options->addArguments(['--headless=new', '--disable-gpu', '--no-sandbox', '--window-size=1280,900']);

            try {
                self::$chrome = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], 'http://'.self::HOST.':'.self::PORT);
                self::$chrome->manage()->timeouts()->setScriptTimeout(30);
            } catch (Throwable $throwable) {
                self::markTestSkipped('No Chrome session starts: '.strtok($throwable->getMessage(), "\n"));
            }
        }

        return self::$chrome;
    }

    private function open(string $path): void
    {
        $this->chrome()->request('GET', 'http://'.self::HOST.':'.self::PORT.$path);
    }

    private function signIn(): void
    {
        $this->open('/login');
        $this->element('[name=_username]')->sendKeys('ada');
        $this->element('[name=_password]')->sendKeys('secret'.WebDriverKeys::ENTER);
        $this->waitUntil('!location.href.endsWith("/login")');
    }

    /**
     * @param array<string, array<string, string>> $headers
     */
    private function headers(array $headers): void
    {
        $this->chrome()->manage()->addCookie(new Cookie('headers', rawurlencode(json_encode($headers, \JSON_THROW_ON_ERROR))));
    }

    /**
     * Opens the form and waits for its first preview, or for that of the body given.
     */
    private function edit(string $query = '', ?string $body = null, string $language = 'en'): void
    {
        $this->emulate('setUserAgentOverride', ['userAgent' => 'Mozilla/5.0 (Macintosh) Chrome', 'acceptLanguage' => $language]);
        $this->open(self::EDIT_PATH.$query);
        $this->waitUntil('window.previews > 0');

        if (null !== $body) {
            $this->fill('article_body', $body);
            $this->waitUntil('window.previews > 1');
        }
    }

    private function fill(string $id, string $value): void
    {
        $this->read('(() => { const field = document.getElementById("'.$id.'"); field.value = '.json_encode($value, \JSON_THROW_ON_ERROR).'; field.dispatchEvent(new Event("input", {bubbles: true})); })()');
    }

    private function type(string $id, string $text): void
    {
        $this->chrome()->findElement(WebDriverBy::id($id))->sendKeys($text);
    }

    private function element(string $selector): WebDriverElement
    {
        return $this->chrome()->findElement(WebDriverBy::cssSelector($selector));
    }

    private function button(string $text): WebDriverElement
    {
        return $this->chrome()->findElement(WebDriverBy::xpath('//section//button[normalize-space()="'.$text.'"]'));
    }

    private function inFrame(callable $do): void
    {
        $this->chrome()->switchTo()->frame($this->element('.phil-live-preview__frame'));

        try {
            $do();
        } finally {
            $this->chrome()->switchTo()->defaultContent();
        }
    }

    /**
     * @return list<string> the windows, that of the form first, once there are as many
     */
    private function windows(int $number): array
    {
        $this->chrome()->wait(10, 100)->until(fn (): bool => $number === \count($this->handles()));

        return $this->handles();
    }

    private function shown(string $selector): mixed
    {
        return $this->read(self::FRAME.'.contentDocument.querySelector('.json_encode($selector, \JSON_THROW_ON_ERROR).').textContent');
    }

    private function message(): mixed
    {
        return $this->read('document.querySelector(".phil-live-preview__status").textContent');
    }

    private function word(string $key): string
    {
        return self::$words['phil_live_preview.'.$key];
    }

    private function waitForTitle(string $title): void
    {
        $this->waitUntil(json_encode($title, \JSON_THROW_ON_ERROR).' === '.self::FRAME.'.contentDocument.querySelector("h1")?.textContent');
    }

    private function waitForStatus(string $key): void
    {
        $this->waitUntil(json_encode($this->word($key), \JSON_THROW_ON_ERROR).' === document.querySelector(".phil-live-preview__status").textContent');
    }

    private function waitUntil(string $condition): void
    {
        try {
            self::assertTrue($this->chrome()->wait(15, 100)->until(fn (): bool => true === $this->read('Boolean('.$condition.')')));
        } catch (Throwable $throwable) {
            self::fail($condition.' never came: '.$throwable->getMessage().' '.json_encode($this->read('document.querySelector(".phil-live-preview__status")?.textContent')));
        }
    }

    /**
     * @return list<string>
     */
    private function handles(): array
    {
        return array_values(array_filter($this->chrome()->getWindowHandles(), is_string(...)));
    }

    private function driver(): RemoteWebDriver
    {
        $driver = $this->chrome()->getWebDriver();
        self::assertInstanceOf(RemoteWebDriver::class, $driver);

        return $driver;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function emulate(string $command, array $parameters): void
    {
        $this->driver()->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => 'Emulation.'.$command, 'params' => $parameters]);
    }

    private function text(string $expression): string
    {
        $text = $this->read($expression);
        self::assertIsString($text);

        return $text;
    }

    private function read(string $expression): mixed
    {
        return $this->chrome()->executeScript('return '.$expression);
    }

    private function async(string $body): mixed
    {
        return $this->chrome()->executeAsyncScript('const done = arguments[arguments.length - 1]; (async () => { '.$body.' })().then(done, (error) => done("error: " + error));');
    }
}
