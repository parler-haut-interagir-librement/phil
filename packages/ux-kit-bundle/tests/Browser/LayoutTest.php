<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Browser;

use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\UxKitBundle\Test\BrowserTestCase;
use Phil\UxKitBundle\Test\RecipesPage;
use Phil\UxKitBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A page that extends the layout of the kit, in clear and under the strict policy: axe-core on the whole document, and
 * the link to the content at the keyboard. Then what the base of phil-ux does on such a page: a part with its own scheme,
 * on the screen and on paper.
 */
#[CoversNothing]
final class LayoutTest extends BrowserTestCase
{
    #[Override]
    protected static function recipesPage(): RecipesPage
    {
        return new RecipesPage(
            new TestKernel('test', true),
            TestKernel::KIT_DIR,
            __DIR__.'/layout',
            TestKernel::KIT_DIR.'/../ux-css/dist/phil-ux.css',
            sys_get_temp_dir().'/phil-ux-kit-browser-layout',
            __DIR__.'/node_modules/@hotwired/stimulus/dist/stimulus.js',
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function plainAndStrict(): iterable
    {
        yield 'clear' => ['index.html'];
        yield 'clear under a strict policy' => ['strict.html'];
    }

    #[DataProvider('plainAndStrict')]
    public function testThePagePassesAxe(string $page): void
    {
        $this->open($page);
        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));
        $this->perform('window.audit = null; axe.run(document).then((results) => { window.audit = results.violations.map((violation) => violation.id); });');
        $this->waitUntil('window.audit !== null');

        self::assertSame([], $this->read('window.audit'));
    }

    #[DataProvider('plainAndStrict')]
    public function testTheFirstTabReachesTheLinkToTheContentAndShowsIt(string $page): void
    {
        $this->open($page);
        $this->press(WebDriverKeys::TAB);
        $this->waitForFocus('[data-slot="skip-link"]');
        $this->waitUntil('(() => { const box = document.activeElement.getBoundingClientRect(); return box.width > 1 && box.height > 1 && box.top >= 0; })()');
        $this->press(WebDriverKeys::ENTER);

        $this->waitUntil('location.hash === "#main"');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function schemes(): iterable
    {
        yield 'a dark band in a light page' => ['light', 'dark'];
        yield 'a light band in a dark page' => ['dark', 'light'];
    }

    #[DataProvider('schemes')]
    public function testAPartWithItsOwnSchemeTakesItsColoursAndStaysLegible(string $page, string $part): void
    {
        $expected = $this->coloursOfAPageIn($part);
        $this->openWithABand($page, $part);

        self::assertSame($expected, $this->read('look("#band")'));
        self::assertNotSame($this->read('look("html")'), $this->read('look("#band")'));

        $this->perform((string) file_get_contents(__DIR__.'/node_modules/axe-core/axe.min.js'));
        $this->perform('window.audit = null; axe.run("#band", {runOnly: ["color-contrast"]}).then((results) => { window.audit = [results.violations.length, results.incomplete.length, results.passes.length]; });');
        $this->waitUntil('window.audit !== null');
        self::assertSame([0, 0, 1], $this->read('window.audit'), 'the violations, what axe cannot judge, and the rule that passes');
    }

    #[DataProvider('schemes')]
    public function testAPageAndItsPartsAreLightOnPaper(string $page, string $part): void
    {
        $light = $this->coloursOfAPageIn('light');
        $this->emulate([], 'print');

        try {
            $this->openWithABand($page, $part);

            self::assertSame($light, $this->read('look("html")'), 'the page');
            self::assertSame($light, $this->read('look("#band")'), 'the band');
        } finally {
            $this->emulate();
        }
    }

    /**
     * A page in a scheme, with a band in the other: a plain text, a muted one and a link.
     */
    private function openWithABand(string $page, string $part): void
    {
        $this->open('index.html');
        $this->perform(\sprintf('window.look = (selector) => { const style = getComputedStyle(document.querySelector(selector)); return [style.color, style.backgroundColor, style.accentColor]; }; document.documentElement.dataset.theme = "%s"; document.querySelector("main").innerHTML = \'<section id="band" data-theme="%s"><p>Votes</p><figure><figcaption>Before the evening</figcaption></figure><p><a href="#main">Vote</a></p></section>\'', $page, $part));
    }

    /**
     * @return list<string> The text, the surface and the accent of a whole page in a scheme, on the screen
     */
    private function coloursOfAPageIn(string $scheme): array
    {
        $this->open('index.html');
        $colours = $this->read(\sprintf('(() => { document.documentElement.dataset.theme = "%s"; const style = getComputedStyle(document.documentElement); return [style.color, style.backgroundColor, style.accentColor]; })()', $scheme));
        self::assertIsArray($colours);

        return array_values(array_filter($colours, \is_string(...)));
    }
}
