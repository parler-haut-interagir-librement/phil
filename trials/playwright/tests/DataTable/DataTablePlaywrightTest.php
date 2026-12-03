<?php

declare(strict_types=1);

namespace Phil\PlaywrightTrial\DataTable;

use Override;
use Phil\DataTableBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use Playwright\Network\RouteInterface;
use Playwright\Page\PageInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Uri\WhatWg\Url;

/**
 * The scenarios of packages/data-table-bundle/tests/Browser/DataTableBrowserTest.php, driven by Playwright: no web
 * server and no port, the page and the requests of Live Component handled by the kernel of the test, the scripts and
 * the stylesheet served from where they are installed.
 */
#[CoversNothing]
final class DataTablePlaywrightTest extends PlaywrightTestCase
{
    private const string PACKAGE = __DIR__.'/../../../../packages/data-table-bundle';

    private const string VENDOR = __DIR__.'/../../../../vendor';

    private const int TIMEOUT = 10_000;

    private PageInterface $page;

    /**
     * @param array<mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel('test', true);
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        if (!is_file(self::PACKAGE.'/tests/Browser/node_modules/@hotwired/stimulus/dist/stimulus.js')) {
            self::markTestSkipped('Stimulus is missing: run `npm ci --ignore-scripts` in '.self::PACKAGE.'/tests/Browser.');
        }

        $assets = [
            '/assets/stimulus.js' => [self::PACKAGE.'/tests/Browser/node_modules/@hotwired/stimulus/dist/stimulus.js', 'text/javascript'],
            '/assets/live_controller.js' => [self::VENDOR.'/symfony/ux-live-component/assets/dist/live_controller.js', 'text/javascript'],
            '/assets/table_controller.js' => [self::PACKAGE.'/assets/src/table_controller.js', 'text/javascript'],
            '/assets/data-table.css' => [self::PACKAGE.'/assets/styles/data-table.css', 'text/css'],
        ];

        $page = self::getPlaywrightClient()->getPage();
        self::assertNotNull($page);
        $page->setDefaultTimeout(self::TIMEOUT);
        $page->route('**/assets/**', static function (RouteInterface $route) use ($assets): void {
            $asset = $assets[Url::parse($route->request()->url())?->getPath() ?? ''] ?? null;

            if (null === $asset) {
                $route->fallback();

                return;
            }

            $route->fulfill(['status' => 200, 'contentType' => $asset[1], 'body' => (string) file_get_contents($asset[0])]);
        });

        $this->page = $this->visit('/browser?size=10');
        $this->waitUntil('document.documentElement.dataset.started === "true"');
        $this->waitUntil('null !== window.application.getControllerForElementAndIdentifier(document.querySelector("section.phil-data-table"), "live")');
    }

    public function testAFilterTypedAndSubmittedNarrowsTheTableAndKeepsTheFocus(): void
    {
        $this->waitForStatus('60 résultats.');
        $search = $this->page->locator('input[type=search]');
        $search->click();
        $search->pressSequentially('Book 1');
        // The model of a field follows its typing after Live Component's debounce, as it does for a person.
        usleep(400_000);
        $search->press('Enter');

        $this->waitForStatus('10 résultats.');
        $address = $this->page->evaluate('location.search');
        self::assertIsString($address);
        self::assertStringContainsString('filters', $address);
        $this->waitUntil('document.activeElement.dataset.philFocus === "filter:q"');
    }

    public function testAColumnIsHiddenAndTheFocusStaysOnItsCheckbox(): void
    {
        $headings = $this->page->evaluate('document.querySelectorAll("thead th").length');
        self::assertIsInt($headings);
        $this->page->locator('.phil-data-table__columns summary')->click();
        $this->page->locator('input[data-phil-focus="column:pages"]')->click();

        $this->waitUntil(\sprintf('document.querySelectorAll("thead th").length === %d', $headings - 1));
        $this->waitUntil('document.activeElement.dataset.philFocus === "column:pages"');
        self::assertFalse($this->page->evaluate('document.querySelector(\'input[data-phil-focus="column:pages"]\').checked'));
        self::assertTrue($this->page->evaluate('document.querySelector(".phil-data-table__columns").open'), 'the list of columns stays open');
    }

    public function testASortedHeadingKeepsTheFocus(): void
    {
        $this->page->locator('button[data-phil-focus="sort:title"]')->click();

        $this->waitUntil('document.querySelector("tbody th[scope=row]").textContent.trim().startsWith("Book 60")');
        $this->waitUntil('document.activeElement.dataset.philFocus === "sort:title"');
    }

    public function testTheQuestionOfAnActionIsAModalDialogThatEscapeDismisses(): void
    {
        $ask = 'a[data-phil-focus="ask:archive:1"]';
        $this->page->locator($ask)->click();

        $this->waitUntil('document.querySelector("dialog.phil-data-table__dialog")?.matches(":modal") === true');
        $this->waitUntil('document.activeElement.getAttribute("data-phil--data-table-bundle--table-target") === "dismiss"');

        $this->page->keyboard()->press('Escape');

        $this->waitUntil('document.querySelector("dialog.phil-data-table__dialog") === null');
        $this->waitUntil(\sprintf('document.activeElement.matches(%s)', json_encode($ask, \JSON_THROW_ON_ERROR)));
    }

    private function waitForStatus(string $text): void
    {
        $this->waitUntil(\sprintf('document.querySelector("section.phil-data-table [role=status]").textContent.trim() === %s', json_encode($text, \JSON_THROW_ON_ERROR)));
    }

    private function waitUntil(string $condition): void
    {
        $this->page->waitForFunction('() => { try { return Boolean('.$condition.'); } catch (e) { return false; } }', null, ['timeout' => self::TIMEOUT, 'polling' => 100]);
    }
}
