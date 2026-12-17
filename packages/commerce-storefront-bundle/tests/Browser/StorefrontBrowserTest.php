<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Browser;

use Doctrine\ORM\EntityManagerInterface;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Override;
use Phil\CommerceStorefrontBundle\Tests\Fixtures\Shop;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;
use Throwable;

/**
 * The list, a product, the cart and checkout in a headless Chrome 375 pixels wide, the width of a small phone: each
 * page fits without a horizontal scroll, its controls can be reached, and axe-core finds nothing on it when the kit's
 * browser suite installed it (`npm ci` in the kit's tests/Browser).
 *
 * It needs a chromedriver that drives the installed Chrome; it is skipped, with the reason, when the session cannot
 * start — a chromedriver older than the browser among them.
 */
#[CoversNothing]
final class StorefrontBrowserTest extends TestCase
{
    private const string HOST = 'localhost';

    private const int PORT = 9191;

    private const int DRIVER_PORT = 9591;

    private const int WIDTH = 375;

    private const string AXE = '/packages/ux-kit-bundle/tests/Browser/node_modules/axe-core/axe.min.js';

    private static ?WebServerManager $server = null;

    private ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        $kernel = new TestKernel('test', false);
        $kernel->boot();
        $kernel->resetDatabase();

        $entityManager = $kernel->getContainer()->get('test.entity_manager');
        Assert::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        Shop::seed($entityManager);
        $kernel->shutdown();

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

    public function testTheListFitsASmallPhone(): void
    {
        $this->open('/shop/');

        self::assertStringContainsString('Products', $this->browser()->getTitle());
        $this->assertFits();
        $this->assertAccessible();
    }

    public function testAProductPageFitsAndAddsToTheCart(): void
    {
        $this->open('/shop/products/SHIRT');
        $this->assertFits();
        $this->assertAccessible();

        $this->browser()->findElement(WebDriverBy::cssSelector('form.phil-storefront__add button[type=submit]'))->click();
        $this->browser()->waitFor('.phil-storefront__cart');

        self::assertStringEndsWith('/shop/cart', $this->browser()->getCurrentURL());
        $this->assertFits();
    }

    public function testTheCartAndCheckoutFitASmallPhone(): void
    {
        $this->open('/shop/products/DICE');
        $this->browser()->findElement(WebDriverBy::cssSelector('form.phil-storefront__add button[type=submit]'))->click();
        $this->browser()->waitFor('.phil-storefront__cart');
        $this->assertFits();
        $this->assertAccessible();

        $this->browser()->findElement(WebDriverBy::linkText('Check out'))->click();
        $this->browser()->waitFor('input[name=email]');
        $this->assertFits();
        $this->assertAccessible();

        foreach (['email' => 'buyer@example.com', 'name' => 'Ada Lovelace', 'line1' => '1 Main Street', 'locality' => 'Montreal', 'region' => 'QC', 'country' => 'CA'] as $field => $value) {
            $this->browser()->findElement(WebDriverBy::name($field))->sendKeys($value);
        }

        $this->browser()->findElement(WebDriverBy::cssSelector('form.phil-storefront__form button[type=submit]'))->click();
        $this->browser()->waitFor('input[name=method]');
        $this->assertFits();
        $this->browser()->findElement(WebDriverBy::cssSelector('input[value=pickup]'))->click();
        $this->browser()->findElement(WebDriverBy::cssSelector('form.phil-storefront__form button[type=submit]'))->click();
        $this->browser()->waitFor('input[name=idempotency_key]');
        $this->assertFits();
        $this->assertAccessible();
    }

    private function open(string $path): void
    {
        $this->browser()->request('GET', 'http://'.self::HOST.':'.self::PORT.$path);
    }

    private function browser(): Client
    {
        if ($this->browser instanceof Client) {
            return $this->browser;
        }

        $options = new ChromeOptions();
        $options->addArguments(['--headless=new', '--window-size='.self::WIDTH.',812', '--disable-gpu', '--no-sandbox']);

        try {
            $this->browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT, 'capabilities' => [ChromeOptions::CAPABILITY => $options]], 'http://'.self::HOST.':'.self::PORT);
            $this->browser->request('GET', 'http://'.self::HOST.':'.self::PORT.'/shop/');
            $this->browser->manage()->window()->setSize(new WebDriverDimension(self::WIDTH, 812));
        } catch (Throwable $throwable) {
            $this->browser = null;
            self::markTestSkipped('No Chrome session starts: '.strtok($throwable->getMessage(), "\n"));
        }

        return $this->browser;
    }

    private function assertFits(): void
    {
        $widths = $this->browser()->executeScript('return [document.documentElement.scrollWidth, window.innerWidth];');
        self::assertIsArray($widths);
        self::assertLessThanOrEqual($widths[1], $widths[0], 'The page scrolls sideways at 375 pixels.');
    }

    private function assertAccessible(): void
    {
        // The kit sits in the monorepo, beside the bundle; a split checkout has no axe-core to run.
        $axe = \dirname(__DIR__, 4).self::AXE;

        if (!is_file($axe)) {
            return;
        }

        $this->browser()->executeScript((string) file_get_contents($axe));
        $this->browser()->manage()->timeouts()->setScriptTimeout(30);
        $violations = $this->browser()->executeAsyncScript('const done = arguments[arguments.length - 1]; axe.run(document, {runOnly: {type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]}}).then((result) => done(result.violations.map((violation) => violation.id + ": " + violation.nodes.map((node) => node.target.join(" ")).join(", "))), (error) => done(["axe: " + error]));');
        self::assertSame([], $violations);
    }
}
