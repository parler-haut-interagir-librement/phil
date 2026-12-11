# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `ExchangeRate` | How many units of one currency a unit of another is worth on a day, as an exact ratio, with its source. |
| `ExchangeRates` | The port behind which the rate between two currencies on a day is read. |
| `ReferenceRates` | The rates of a reference source, any pair crossed through its reference currency. |
| `ReferenceRateSource` | The port behind which a source gives its rates for a day. |
| `ReferenceQuotes` | The rates a source publishes for one day, each from its reference currency. |
| `BankOfCanadaRateSource` | The daily rates of the Bank of Canada, from its Valet API. |
| `EuropeanCentralBankRateSource` | The euro reference rates of the European Central Bank, from its file of the last 90 days. |
| `EuropeanCentralBankHistoryRateSource` | Every euro reference rate of the European Central Bank since 1999, from the ZIP archive of its CSV file. |
| `FixedRateSource` | Rates set by the application, the same for every day from the day they were observed. |
| `DailyCachedRateSource` | A source asked once per day, its answer kept in a cache pool. |
| `IndicativePricing` | The indicative price of a sale price in the visitor's currency, at today's rate. |
| `IndicativePrice` | The sale price, the indicative price and the rate between them. |
| `VisitorCurrency` | Which currency to show a visitor, among those offered. |
| `IndicativePriceFormatter` | Writes an indicative price for a locale, with unambiguous symbols. |
| `FormattedIndicativePrice` | Both amounts, the rate's date and its source, written for a locale. |
| `PhilCurrencyDisplayBundle` | The Symfony bundle: the cached source, the services, the filter and the menu. |
| `Twig\CurrencyDisplayExtension` | Declares the filter `indicative_price` and the function `currency_menu()`. |
| `Twig\CurrencyDisplayRuntime` | Words the indicative price for the visitor of the request, and gives the menu. |
| `Twig\CurrencyMenu` | The offered currencies by code with their names, and the one the visitor sees. |
| `Http\CurrencyChoiceController` | Keeps the menu's choice in a cookie and goes back to a page of the site. |
| `Exception\CurrencyDisplayException` | Every exception the library throws. |
| `Exception\InvalidRate` | A rate that cannot be one, or applied to another currency. |
| `Exception\RateUnavailable` | No rate to show: not quoted, nothing on or before the day, or no answer. |
| `Exception\ConversionOutOfRange` | An exact arithmetic that leaves the native integer. |
