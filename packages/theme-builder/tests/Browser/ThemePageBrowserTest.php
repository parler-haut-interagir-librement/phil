<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverElement;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The theme page in a headless Chrome 320 pixels wide, dressed by phil-ux and under a strict Content Security Policy:
 * its form without JavaScript, then its sliders and its live preview, when the browser suite of the PHIL UX kit
 * installed Stimulus and axe-core (`npm ci` in the kit's tests/Browser).
 *
 * It needs a chromedriver that drives the installed Chrome; it is skipped, with the reason, when the session cannot
 * start.
 */
#[CoversNothing]
final class ThemePageBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9626;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9627;

    private const int WIDTH = 320;

    private const string BRAND = '#phil-color-brand';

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

    public function testWithoutAScriptTheWellAndTheButtonAreEnough(): void
    {
        $this->open();
        $this->script('document.cookie = "noscript=1; path=/";');
        $this->open();
        self::assertFalse($this->find(self::BRAND)->isDisplayed());

        $this->script('document.getElementById("phil-color-brand-well").value = "#26a269"; document.getElementById("phil-color-accent-well").value = "#c64600";');
        $this->find('#phil-theme-with-accent')->click();
        $this->find('form button')->sendKeys(WebDriverKeys::ENTER);
        $this->browser()->wait(10)->until(fn (): bool => str_contains($this->browser()->getCurrentURL(), 'brand=%2326a269'));

        self::assertStringContainsString('with_accent=1&accent=%23c64600', $this->browser()->getCurrentURL());
        self::assertSame('#26a269', $this->script('return document.getElementById("phil-color-brand-well").value;'));
        self::assertSame(26, $this->script('return document.querySelectorAll("section[data-theme=light] .phil-theme-tone").length;'));
        $this->assertSound();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['en'];
        yield 'French' => ['fr'];
    }

    #[DataProvider('languages')]
    public function testThePageIsSoundInBothLanguages(string $language): void
    {
        $this->open('?brand=%23ffff00&with_accent=1&accent=%23000080&contrast=AAA', $language);
        self::assertSame($language, $this->script('return document.documentElement.lang;'));
        $this->script('document.querySelector("details").open = true;');
        $this->assertSound();

        $this->open('?brand=nope', $language);
        $this->assertSound();
    }

    public function testBothSchemesAreShownWhateverThatOfThePage(): void
    {
        $this->open('?brand=%231a5fb4');
        $backgrounds = $this->script('return [...document.querySelectorAll(".phil-theme-preview")].map((preview) => getComputedStyle(preview).backgroundColor);');

        self::assertIsArray($backgrounds);
        self::assertCount(2, $backgrounds);
        self::assertNotSame($backgrounds[0], $backgrounds[1]);

        $this->script('document.documentElement.dataset.theme = "dark";');
        self::assertSame($backgrounds, $this->script('return [...document.querySelectorAll(".phil-theme-preview")].map((preview) => getComputedStyle(preview).backgroundColor);'));
    }

    public function testTheTextTheSlidersAndTheWellAgree(): void
    {
        $this->open('?brand=%231a5fb4');
        $this->needStimulus();

        self::assertTrue($this->find(self::BRAND)->isDisplayed());
        self::assertSame(['brand'], $this->script('return [...new FormData(document.querySelector("form")).keys()].filter((name) => name === "brand");'), 'One field is sent for a colour.');
        self::assertSame('256 degrees, blue', $this->find('#phil-color-brand-hue')->getAttribute('aria-valuetext'));

        $this->find('#phil-color-brand-hue')->sendKeys(WebDriverKeys::HOME);
        self::assertStringEndsWith(' 0.00)', $this->text());
        self::assertSame('0 degrees, pink', $this->find('#phil-color-brand-hue')->getAttribute('aria-valuetext'));

        $this->type('oklch(0.65 0.26 29)');
        self::assertStringStartsWith('Only some screens', $this->find('#phil-color-brand-problem')->getText());
        self::assertSame('true', $this->find(self::BRAND)->getAttribute('aria-invalid'));

        $this->type('#26a269');
        self::assertSame('', $this->find('#phil-color-brand-problem')->getText());
        self::assertSame('#26a269', $this->script('return document.getElementById("phil-color-brand-well").value;'));
    }

    public function testThePreviewFollowsTheSliderAndLeavesItTheFocus(): void
    {
        $this->open('?brand=%231a5fb4');
        $this->needStimulus();
        $this->script('document.querySelector("details").open = true;');
        $slider = $this->find('#phil-color-brand-lightness');

        for ($change = 0; $change < 20; ++$change) {
            $slider->sendKeys([WebDriverKeys::ARROW_RIGHT, WebDriverKeys::ARROW_RIGHT, WebDriverKeys::ARROW_RIGHT]);
            $color = $this->text();
            $this->browser()->wait(10)->until(fn (): bool => true === $this->script('return [...document.querySelectorAll("head link[href*=\'preview.css\']")].some((link) => decodeURIComponent(link.href).includes(arguments[0]));', [$color]));
        }

        self::assertSame(1, $this->script('return document.querySelectorAll("link[href*=\'preview.css\']").length;'), 'One style sheet stays, not one for each change.');
        self::assertSame('phil-color-brand-lightness', $this->script('return document.activeElement.id;'));
        self::assertTrue($this->script('return document.querySelector("details").open;'));
        self::assertSame('This theme reaches every contrast asked for.', $this->announced());
        $this->assertSound();

        $this->type('nope');
        $this->waitForStatus('No theme: a colour has to be corrected.');
        self::assertSame(0, $this->script('return document.querySelectorAll("link[href*=\'preview.css\']").length;'));
    }

    public function testTheResultIsNeverDrawnWithoutItsColours(): void
    {
        $this->open('?brand=%231a5fb4');
        $this->needStimulus();
        $this->script(<<<'JS'
            window.bare = 0;
            new MutationObserver(() => {
                const preview = document.querySelector('.phil-theme-tone');
                if (preview && getComputedStyle(preview).backgroundColor === 'rgba(0, 0, 0, 0)') {
                    window.bare += 1;
                }
            }).observe(document.querySelector('.phil-theme-builder'), { childList: true, subtree: true });
            JS);
        $before = $this->tone();
        $this->type('#26a269');
        $this->browser()->wait(10)->until(fn (): bool => $before !== $this->tone());

        self::assertSame(0, $this->script('return window.bare;'));
    }

    public function testALateAnswerNeverReplacesTheLastOne(): void
    {
        $this->open('?brand=%231a5fb4');
        $this->needStimulus();
        // The answer for red comes two seconds late, even once its request is given up.
        $this->script(<<<'JS'
            const answer = window.fetch;
            window.fetch = async (url, options) => {
                const isLate = url.includes('ff0000');
                const response = await answer(url, isLate ? { headers: options.headers } : options);
                await new Promise((resolve) => setTimeout(resolve, isLate ? 2000 : 0));

                return response;
            };
            JS);
        $this->type('#ff0000');
        usleep(500_000);
        $this->type('#26a269');
        $this->waitForStatus('This theme reaches every contrast asked for.');
        $tone = $this->tone();
        sleep(3);

        self::assertSame($tone, $this->tone());
        self::assertStringContainsString('26a269', (string) $this->find('head link[href*="preview.css"]')->getAttribute('href'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function failures(): iterable
    {
        yield 'an error of the server' => ['error'];
        yield 'a session that ended' => ['session'];
    }

    #[DataProvider('failures')]
    public function testAPreviewThatCannotFollowSaysSo(string $failure): void
    {
        $this->open('?brand=%231a5fb4');
        $this->needStimulus();
        $before = $this->tone();
        $this->script('document.cookie = "broken='.$failure.'; path=/";');
        $this->type('#26a269');
        $this->waitForStatus('The preview could not follow: it still shows the colours before. Use the “Show the theme” button.');
        self::assertSame($before, $this->tone());

        $this->script('document.cookie = "broken=; path=/; max-age=0";');
        $this->type('#26a26a');
        $this->waitForStatus('This theme reaches every contrast asked for.');
        self::assertNotSame($before, $this->tone());
    }

    public function testLeavingThePageTakesItsStyleSheetAway(): void
    {
        $this->open('?brand=%231a5fb4');
        $this->needStimulus();
        $this->type('#26a269');
        $this->browser()->waitFor('head link[href*="preview.css"]');
        $this->script('document.querySelector(".phil-theme-builder").removeAttribute("data-controller");');
        $this->browser()->wait(10)->until(fn (): bool => 0 === $this->script('return document.querySelectorAll("head link[href*=\'preview.css\']").length;'));

        self::assertNull($this->script('return document.getElementById("phil-color-brand-well").getAttribute("name");'), 'The colour fields are still connected.');
    }

    private function open(string $query = '', string $language = 'en'): void
    {
        $this->browser($language)->request('GET', 'http://'.self::HOST.':'.self::PORT.'/admin/theme/'.$query);
        $this->browser()->waitFor('main');
    }

    private function needStimulus(): void
    {
        if (!is_file(\dirname(__DIR__, 3).'/ux-kit-bundle/tests/Browser/node_modules/@hotwired/stimulus/dist/stimulus.js')) {
            self::markTestSkipped("No Stimulus: the kit's browser suite is not installed next to this package.");
        }

        $this->browser()->waitForVisibility(self::BRAND);
    }

    private function type(string $color): void
    {
        $this->find(self::BRAND)->clear();
        $this->find(self::BRAND)->sendKeys($color);
    }

    private function text(): string
    {
        $value = $this->script('return document.querySelector("#phil-color-brand").value;');
        self::assertIsString($value);

        return $value;
    }

    /**
     * The colour of a generated tone as the preview shows it.
     */
    private function tone(): string
    {
        $color = $this->script('return getComputedStyle(document.querySelector("[data-phil-tone=\'--phil-brand-60\']")).backgroundColor;');
        self::assertIsString($color);

        return $color;
    }

    private function announced(): string
    {
        return $this->find('p[data-phil--theme-builder--preview-target=status]')->getText();
    }

    private function waitForStatus(string $status): void
    {
        $this->browser()->wait(10)->until(fn (): bool => $status === $this->announced(), 'The status is "'.$this->announced().'".');
        self::assertSame($status, $this->announced());
    }

    private function find(string $selector): WebDriverElement
    {
        return $this->browser()->findElement(WebDriverBy::cssSelector($selector));
    }

    /**
     * @param list<mixed> $arguments
     */
    private function script(string $script, array $arguments = []): mixed
    {
        return $this->browser()->executeScript($script, $arguments);
    }

    private function browser(string $language = 'en'): Client
    {
        if ($this->browser instanceof Client) {
            return $this->browser;
        }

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
    private function assertSound(): void
    {
        $widths = $this->script('return [document.documentElement.scrollWidth, window.innerWidth];');
        self::assertIsArray($widths);
        self::assertLessThanOrEqual($widths[1], $widths[0], 'The page scrolls sideways at 320 pixels.');
        $axe = \dirname(__DIR__, 3).'/ux-kit-bundle/tests/Browser/node_modules/axe-core/axe.min.js';

        if (!is_file($axe)) {
            return;
        }

        $this->script((string) file_get_contents($axe));
        $this->browser()->manage()->timeouts()->setScriptTimeout(30);
        $violations = $this->browser()->executeAsyncScript('const done = arguments[arguments.length - 1]; axe.run(document, {runOnly: {type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]}}).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error]));');
        self::assertSame([], $violations);
    }
}
