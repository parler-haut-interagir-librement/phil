<?php

declare(strict_types=1);

namespace Phil\PlaywrightTrial\Checkin;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\Checkin\CheckpointId;
use Phil\CheckinBundle\Infrastructure\Doctrine\DoctrineCheckInLedger;
use Phil\CheckinBundle\Infrastructure\Http\DeskConfig;
use Phil\CheckinBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use Playwright\Network\RouteInterface;
use Playwright\Page\PageInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Uri\WhatWg\Url;

/**
 * The scenario of packages/checkin-bundle/tests/Browser/CheckinDeskBrowserTest.php, driven by Playwright: no web
 * server and no port, the requests of the page handled by the kernel of the test, the scripts served from where they
 * are installed, and the network cut by the browser context.
 */
#[CoversNothing]
final class CheckinDeskPlaywrightTest extends PlaywrightTestCase
{
    private const string BROWSER_TESTS = __DIR__.'/../../../../packages/checkin-bundle/tests/Browser';

    private const string ASSETS = __DIR__.'/../../../../packages/checkin-bundle/assets/src';

    private const int TIMEOUT = 10_000;

    /**
     * @param array<mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel(TestKernel::BROWSER, true);
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        if (!is_file(self::BROWSER_TESTS.'/node_modules/@hotwired/stimulus/dist/stimulus.js')) {
            self::markTestSkipped('Stimulus is missing: run `npm ci --ignore-scripts` in '.self::BROWSER_TESTS.'.');
        }

        // A new ledger for each run: the file lives in the cache of the kernel's browser environment.
        $ledger = new TestKernel(TestKernel::BROWSER, true)->getCacheDir().'/checkin.sqlite';

        if (is_file($ledger)) {
            unlink($ledger);
        }

        $container = self::bootKernel()->getContainer();
        $connection = $container->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        foreach (new DoctrineCheckInLedger($connection)->configureSchema(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    public function testADeskKeepsCheckingInOfflineAndSynchronisesOnceBack(): void
    {
        $page = $this->desk();
        $this->waitUntil($page, 'document.documentElement.dataset.started === "true"');
        $this->waitUntil($page, 'document.querySelector("form").dataset.store === "indexeddb"');
        $this->waitUntil($page, 'document.querySelector("form").dataset.pending === "0"');
        $this->waitUntil($page, 'document.querySelector("p").textContent === "Online"');

        $this->scan($page, 'CODE-1');
        $this->waitForResult($page, 'Admitted — Élise');

        $page->context()->setOffline(true);
        $this->waitUntil($page, 'document.querySelector("p").textContent === "Offline"');

        $this->scan($page, 'CODE-2');
        $this->waitForResult($page, 'Admitted — (decided offline)');
        $this->scan($page, 'CODE-1');
        $this->waitForResult($page, 'Already admitted — (decided offline)');
        $this->scan($page, 'NOPE');
        $this->waitForResult($page, 'Unknown code — (decided offline)');
        $this->waitUntil($page, 'document.querySelector("p").textContent === "Offline · 2 scans to send"');
        $this->waitUntil($page, 'document.activeElement === document.querySelector("input")');

        $page->context()->setOffline(false);
        $this->waitUntil($page, 'document.querySelector("form").dataset.pending === "0"');
        $this->waitUntil($page, 'document.querySelector("p").textContent === "Online"');

        $this->scan($page, 'CODE-2');
        $this->waitForResult($page, 'Already admitted');
        self::assertFalse($page->evaluate('document.querySelector("output").textContent.includes("decided offline")'));
    }

    /**
     * The page of the desk, written as the router of the Panther suite writes it, and its scripts, both answered by
     * the browser context before the kernel sees the request.
     */
    private function desk(): PageInterface
    {
        $desk = self::getContainer()->get('test.'.DeskConfig::class);
        self::assertInstanceOf(DeskConfig::class, $desk);
        $config = htmlspecialchars(json_encode($desk->for(CheckpointId::of('hall')), \JSON_THROW_ON_ERROR), \ENT_QUOTES);

        $scripts = ['/assets/stimulus.js' => self::BROWSER_TESTS.'/node_modules/@hotwired/stimulus/dist/stimulus.js'];

        foreach (['checkin_desk_controller.js', 'lib/csrf.js', 'lib/decide.js', 'lib/i18n.js', 'lib/offline.js', 'lib/store.js'] as $script) {
            $scripts['/assets/checkin/'.$script] = self::ASSETS.'/'.$script;
        }

        $page = self::getPlaywrightClient()->getPage();
        self::assertNotNull($page);
        $page->setDefaultTimeout(self::TIMEOUT);
        $page->route('**/assets/**', static function (RouteInterface $route) use ($scripts): void {
            $file = $scripts[Url::parse($route->request()->url())?->getPath() ?? ''] ?? null;

            if (null === $file) {
                $route->fallback();

                return;
            }

            $route->fulfill(['status' => 200, 'contentType' => 'text/javascript', 'body' => (string) file_get_contents($file)]);
        });
        $page->route(self::getPlaywrightClient()->getBaseUrl().'/', static function (RouteInterface $route) use ($config): void {
            $route->fulfill(['status' => 200, 'contentType' => 'text/html; charset=utf-8', 'body' => <<<HTML
                <!doctype html>
                <html lang="en">
                <head>
                    <meta charset="utf-8">
                    <title>Check-in</title>
                    <script type="importmap">{"imports": {"@hotwired/stimulus": "/assets/stimulus.js"}}</script>
                    <script type="module">
                        import { Application } from '@hotwired/stimulus';
                        import DeskController from '/assets/checkin/checkin_desk_controller.js';

                        const application = Application.start();
                        application.register('phil--checkin-bundle--checkin-desk', DeskController);
                        window.application = application;
                        document.documentElement.dataset.started = 'true';
                    </script>
                </head>
                <body>
                    <form data-controller="phil--checkin-bundle--checkin-desk"
                          data-phil--checkin-bundle--checkin-desk-config-value="{$config}"
                          data-action="phil--checkin-bundle--checkin-desk#submit">
                        <label>Code <input data-phil--checkin-bundle--checkin-desk-target="code" autocomplete="off" autofocus></label>
                        <output data-phil--checkin-bundle--checkin-desk-target="result" role="status"></output>
                        <p data-phil--checkin-bundle--checkin-desk-target="state"></p>
                    </form>
                </body>
                </html>
                HTML]);
        });

        return $this->visit('/');
    }

    private function scan(PageInterface $page, string $code): void
    {
        $field = $page->locator('input');
        $field->fill($code);
        $field->press('Enter');
    }

    private function waitForResult(PageInterface $page, string $text): void
    {
        $this->waitUntil($page, \sprintf('document.querySelector("output").textContent.startsWith(%s)', json_encode($text, \JSON_THROW_ON_ERROR)));
    }

    private function waitUntil(PageInterface $page, string $condition): void
    {
        $page->waitForFunction('() => { try { return Boolean('.$condition.'); } catch (e) { return false; } }', null, ['timeout' => self::TIMEOUT, 'polling' => 100]);
    }
}
