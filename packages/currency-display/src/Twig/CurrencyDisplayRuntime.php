<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Twig;

use Phil\CurrencyDisplay\BankOfCanadaRateSource;
use Phil\CurrencyDisplay\EuropeanCentralBankRateSource;
use Phil\CurrencyDisplay\IndicativePrice;
use Phil\CurrencyDisplay\IndicativePriceFormatter;
use Phil\CurrencyDisplay\IndicativePricing;
use Phil\CurrencyDisplay\VisitorCurrency;
use Phil\Money\Currency;
use Phil\Money\Money;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * The indicative price worded in the page's language, and the currency menu, for the visitor of the current request.
 *
 * The sentences are the translations of the `phil_currency_display` domain, in English and French in the package; an
 * application rewords them, or adds a language, with its own translations of the same keys.
 */
final readonly class CurrencyDisplayRuntime implements RuntimeExtensionInterface
{
    public const string DOMAIN = 'phil_currency_display';

    public const string OTHER_SOURCE = 'phil_currency_display.indicative.other';

    /** The sources the package names in each language, by the name their rates carry. */
    public const array SOURCE_MESSAGES = [
        BankOfCanadaRateSource::SOURCE => 'phil_currency_display.indicative.bank_of_canada',
        EuropeanCentralBankRateSource::SOURCE => 'phil_currency_display.indicative.european_central_bank',
    ];

    public function __construct(
        private IndicativePricing $pricing,
        private IndicativePriceFormatter $formatter,
        private VisitorCurrency $visitors,
        private RequestStack $requests,
        private TranslatorInterface $translator,
        private string $cookie,
    ) {
    }

    /**
     * @param string|null $currency the code of the currency to show, the visitor's when none is given
     *
     * @return string the sentence, or an empty string when there is no indicative price to show
     */
    public function indicativePrice(Money $sale, ?string $currency = null): string
    {
        $price = $this->pricing->of($sale, null === $currency ? $this->visitorCurrency($sale->currency) : Currency::of($currency));

        if (!$price instanceof IndicativePrice) {
            return '';
        }

        $formatted = $this->formatter->format($price, $this->translator->getLocale());

        return $this->translator->trans(self::SOURCE_MESSAGES[$formatted->source] ?? self::OTHER_SOURCE, [
            '%sale%' => $formatted->sale,
            '%indicative%' => $formatted->indicative,
            '%date%' => $formatted->rateDate,
            '%source%' => $formatted->source,
        ], self::DOMAIN);
    }

    public function menu(): CurrencyMenu
    {
        $locale = $this->translator->getLocale();
        $names = [];

        foreach ($this->visitors->offered() as $currency) {
            $names[$currency->code] = $currency->name($locale);
        }

        $first = $this->visitors->offered()[0] ?? null;

        return new CurrencyMenu($names, null === $first ? '' : $this->visitorCurrency($first)->code);
    }

    private function visitorCurrency(Currency $fallback): Currency
    {
        $request = $this->requests->getCurrentRequest();
        // A cookie named `name[]` reaches PHP as an array, which get() refuses with an exception: a page must not fail.
        $chosen = $request?->cookies->all()[$this->cookie] ?? null;

        return $this->visitors->resolve(\is_string($chosen) ? $chosen : null, $request?->getPreferredLanguage(), $fallback);
    }
}
