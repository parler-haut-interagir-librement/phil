<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit\Twig;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CurrencyDisplay\BankOfCanadaRateSource;
use Phil\CurrencyDisplay\EuropeanCentralBankRateSource;
use Phil\CurrencyDisplay\ExchangeRate;
use Phil\CurrencyDisplay\FixedRateSource;
use Phil\CurrencyDisplay\IndicativePriceFormatter;
use Phil\CurrencyDisplay\IndicativePricing;
use Phil\CurrencyDisplay\ReferenceQuotes;
use Phil\CurrencyDisplay\ReferenceRates;
use Phil\CurrencyDisplay\Twig\CurrencyDisplayExtension;
use Phil\CurrencyDisplay\Twig\CurrencyDisplayRuntime;
use Phil\CurrencyDisplay\Twig\CurrencyMenu;
use Phil\CurrencyDisplay\VisitorCurrency;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader as TemplateLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(CurrencyDisplayRuntime::class)]
#[CoversClass(CurrencyDisplayExtension::class)]
#[CoversClass(CurrencyMenu::class)]
final class CurrencyDisplayRuntimeTest extends TestCase
{
    private const string TRANSLATIONS = __DIR__.'/../../../translations';

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function sentences(): iterable
    {
        yield 'the Bank of Canada in English' => ['en', BankOfCanadaRateSource::SOURCE, 'about US$15.01 at the Bank of Canada rate of Dec 8, 2026'];
        yield 'the Bank of Canada in French' => ['fr', BankOfCanadaRateSource::SOURCE, "environ 15,01\u{a0}\$US au taux du 8 déc. 2026 de la Banque du Canada"];
        yield 'the European Central Bank in English' => ['en', EuropeanCentralBankRateSource::SOURCE, 'about US$15.01 at the European Central Bank rate of Dec 8, 2026'];
        yield 'the European Central Bank in French' => ['fr', EuropeanCentralBankRateSource::SOURCE, "environ 15,01\u{a0}\$US au taux du 8 déc. 2026 de la Banque centrale européenne"];
        yield 'a source of the application in English' => ['en', 'Gnome Treasury', 'about US$15.01 at the Gnome Treasury rate of Dec 8, 2026'];
        yield 'a source of the application in French' => ['fr', 'Trésor des gnomes', "environ 15,01\u{a0}\$US au taux du 8 déc. 2026 (Trésor des gnomes)"];
    }

    #[DataProvider('sentences')]
    public function testThePackageWordsTheIndicativePriceInEnglishAndFrench(string $locale, string $source, string $sentence): void
    {
        $runtime = $this->runtime($this->request(['shop_currency' => 'USD']), $locale, $source);

        self::assertSame($sentence, $runtime->indicativePrice($this->sale()));
    }

    public function testAnApplicationRewordsASentenceWithItsOwnTranslation(): void
    {
        $translator = $this->translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['phil_currency_display.indicative.bank_of_canada' => '≈ %indicative% (%sale% charged, rate of %date%)'], 'en', CurrencyDisplayRuntime::DOMAIN);

        $runtime = $this->runtime($this->request(['shop_currency' => 'USD']), 'en', BankOfCanadaRateSource::SOURCE, $translator);

        self::assertSame('≈ US$15.01 (CA$19.99 charged, rate of Dec 8, 2026)', $runtime->indicativePrice($this->sale()));
    }

    public function testACurrencyMayBeAskedRatherThanTheVisitors(): void
    {
        $runtime = $this->runtime($this->request(['shop_currency' => 'USD']), 'en');

        self::assertSame('about €13.68 at the Bank of Canada rate of Dec 8, 2026', $runtime->indicativePrice($this->sale(), 'EUR'));
    }

    public function testTheRegionOfTheVisitorsLanguageGivesTheCurrency(): void
    {
        $request = $this->request([]);
        $request->headers->set('Accept-Language', 'fr-FR,fr;q=0.9');

        self::assertSame('about €13.68 at the Bank of Canada rate of Dec 8, 2026', $this->runtime($request, 'en')->indicativePrice($this->sale()));
    }

    public function testAChoiceThatIsNotTextIsIgnored(): void
    {
        $request = $this->request([]);
        $request->cookies->set('shop_currency', ['USD']);
        $request->headers->set('Accept-Language', 'en-US');

        self::assertSame('about US$15.01 at the Bank of Canada rate of Dec 8, 2026', $this->runtime($request, 'en')->indicativePrice($this->sale()));
    }

    public function testNothingIsShownWhenTheVisitorSeesTheSalesCurrency(): void
    {
        self::assertSame('', $this->runtime($this->request([]), 'en')->indicativePrice($this->sale()));
        self::assertSame('', $this->runtime(null, 'en')->indicativePrice($this->sale()));
    }

    public function testNothingIsShownWithoutARate(): void
    {
        self::assertSame('', $this->runtime($this->request(['shop_currency' => 'USD']), 'en')->indicativePrice($this->sale(), 'GBP'));
    }

    public function testTheMenuListsTheOfferedCurrenciesInThePagesLanguage(): void
    {
        $menu = $this->runtime($this->request(['shop_currency' => 'EUR']), 'fr')->menu();

        self::assertSame(['CAD' => 'dollar canadien', 'USD' => 'dollar des États-Unis', 'EUR' => 'euro'], $menu->currencies);
        self::assertSame('EUR', $menu->selected);
    }

    public function testTheMenuSelectsTheRegionOfTheLanguageThenTheFirstCurrency(): void
    {
        $request = $this->request([]);
        $request->headers->set('Accept-Language', 'en-US');

        self::assertSame('USD', $this->runtime($request, 'en')->menu()->selected);
        self::assertSame('CAD', $this->runtime($this->request([]), 'en')->menu()->selected);
        self::assertSame('CAD', $this->runtime(null, 'en')->menu()->selected);
    }

    public function testAMenuOfNothing(): void
    {
        $runtime = new CurrencyDisplayRuntime($this->pricing('x'), new IndicativePriceFormatter(), new VisitorCurrency(), new RequestStack(), $this->translator('en'), 'shop_currency');

        self::assertEquals(new CurrencyMenu([], ''), $runtime->menu());
    }

    public function testTheExtensionHandsTheFilterAndTheMenuToTheRuntime(): void
    {
        $runtime = $this->runtime($this->request(['shop_currency' => 'USD']), 'en');
        $twig = new Environment(new TemplateLoader(['page' => '{{ price|indicative_price }}|{{ price|indicative_price("EUR") }}|{{ currency_menu().selected }}']));
        $twig->addExtension(new CurrencyDisplayExtension());
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([CurrencyDisplayRuntime::class => static fn (): CurrencyDisplayRuntime => $runtime]));

        self::assertSame(
            'about US$15.01 at the Bank of Canada rate of Dec 8, 2026|about €13.68 at the Bank of Canada rate of Dec 8, 2026|USD',
            $twig->render('page', ['price' => $this->sale()]),
        );
    }

    private function runtime(?Request $request, string $locale, string $source = BankOfCanadaRateSource::SOURCE, ?Translator $translator = null): CurrencyDisplayRuntime
    {
        $requests = new RequestStack();

        if ($request instanceof Request) {
            $requests->push($request);
        }

        return new CurrencyDisplayRuntime(
            $this->pricing($source),
            new IndicativePriceFormatter(),
            new VisitorCurrency(Currency::of('CAD'), Currency::of('USD'), Currency::of('EUR')),
            $requests,
            $translator ?? $this->translator($locale),
            'shop_currency',
        );
    }

    private function pricing(string $source): IndicativePricing
    {
        $day = new DateTimeImmutable('2026-12-08', new DateTimeZone('UTC'));
        $cad = Currency::of('CAD');
        $quotes = new ReferenceQuotes(
            $cad,
            $day,
            $source,
            ExchangeRate::ofDecimal($cad, Currency::of('USD'), '0.7510', $day, $source),
            ExchangeRate::ofDecimal($cad, Currency::of('EUR'), '0.6844', $day, $source),
        );

        return new IndicativePricing(new ReferenceRates(new FixedRateSource($quotes)), new MockClock('2026-12-09 15:00:00 UTC'));
    }

    private function translator(string $locale): Translator
    {
        $translator = new Translator($locale);
        $translator->addLoader('yaml', new YamlFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('yaml', self::TRANSLATIONS.'/phil_currency_display.'.$language.'.yaml', $language, CurrencyDisplayRuntime::DOMAIN);
        }

        return $translator;
    }

    /**
     * @param array<string, string> $cookies
     */
    private function request(array $cookies): Request
    {
        $request = Request::create('https://shop.test/', cookies: $cookies);
        // Request::create() sends `en-us` unless told otherwise.
        $request->headers->remove('Accept-Language');

        return $request;
    }

    private function sale(): Money
    {
        return Money::ofDecimal('19.99', Currency::of('CAD'));
    }
}
