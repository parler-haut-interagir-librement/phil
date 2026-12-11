<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Functional;

use Override;
use Phil\CurrencyDisplay\Http\CurrencyChoiceController;
use Phil\CurrencyDisplay\PhilCurrencyDisplayBundle;
use Phil\CurrencyDisplay\Tests\Functional\App\TestKernel;
use Phil\CurrencyDisplay\Twig\CurrencyDisplayRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DomCrawler\Crawler;

#[CoversClass(PhilCurrencyDisplayBundle::class)]
#[CoversClass(CurrencyDisplayRuntime::class)]
#[CoversClass(CurrencyChoiceController::class)]
final class IndicativePricesTest extends WebTestCase
{
    private KernelBrowser $browser;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        Clock::set(new MockClock('2026-12-09 15:00:00 UTC'));
        $this->browser = self::createClient();
        $this->browser->catchExceptions(false);
    }

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    public function testAVisitorNothingIsKnownOfSeesTheSalePriceAlone(): void
    {
        $page = $this->browser->request('GET', '/product', server: ['HTTP_ACCEPT_LANGUAGE' => '']);

        self::assertResponseIsSuccessful();
        self::assertSame('', $page->filter('.indicative')->text());
        self::assertSame('CAD', $page->filter('select[name=currency] option[selected]')->attr('value'));
        self::assertSame(['Canadian Dollar (CAD)', 'US Dollar (USD)', 'Euro (EUR)'], $page->filter('option')->each(static fn (Crawler $option): string => $option->text()));
    }

    public function testTheRegionOfTheVisitorsLanguageShowsItsCurrency(): void
    {
        $page = $this->browser->request('GET', '/fr/produit', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9']);

        self::assertSame('environ 13,68 € au taux du 8 déc. 2026 de la Banque du Canada', $this->spaces($page->filter('.indicative')->text()));
        self::assertSame('EUR', $page->filter('option[selected]')->attr('value'));
        self::assertSame('Devise', $page->filter('label')->text());
    }

    public function testTheMenuKeepsTheChoiceAndGoesBackToThePage(): void
    {
        $page = $this->browser->request('GET', '/product?colour=red', server: ['HTTP_ACCEPT_LANGUAGE' => '']);
        $form = $page->selectButton('Show prices')->form(['currency' => 'USD']);

        self::assertSame('/product?colour=red', $form->getValues()['return'] ?? null);
        self::assertStringEndsWith('/currency', $form->getUri());

        $this->browser->submit($form);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/product?colour=red');
        self::assertSame('USD', $this->browser->getCookieJar()->get('shop_currency')?->getValue());

        $page = $this->browser->followRedirect();

        self::assertSame('about US$15.01 at the Bank of Canada rate of Dec 8, 2026', $page->filter('.indicative')->text());
        self::assertSame('USD', $page->filter('option[selected]')->attr('value'));
    }

    public function testACurrencyNotOfferedForgetsTheChoice(): void
    {
        $this->browser->request('POST', '/currency', ['currency' => 'GBP', 'return' => '//evil.test/']);

        self::assertResponseRedirects('/');
        $cookies = $this->browser->getResponse()->headers->getCookies();
        self::assertCount(1, $cookies);
        self::assertSame('shop_currency', $cookies[0]->getName());
        self::assertTrue($cookies[0]->isCleared());
    }

    public function testTheMenuAnswersAPostOnly(): void
    {
        $this->browser->catchExceptions(true);
        $this->browser->request('GET', '/currency');

        self::assertResponseStatusCodeSame(405);
    }

    private function spaces(string $text): string
    {
        return str_replace(["\u{a0}", "\u{202f}"], ' ', $text);
    }
}
