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
 * the link to the content at the keyboard.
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
}
