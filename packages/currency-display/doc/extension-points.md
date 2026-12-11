# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Read rates from another reference source | Implement `ReferenceRateSource`, giving the latest `ReferenceQuotes` on or before the day, or throwing `RateUnavailable` |
| Read rates that have no reference currency | Implement `ExchangeRates`, and pass it to `IndicativePricing` |
| Set the rates yourself | Pass your `ReferenceQuotes` to `FixedRateSource` |
| Ask a source once a day | Wrap it in `DailyCachedRateSource`, with your cache pool and clock |
| Choose which currencies a visitor may see | Pass them to `VisitorCurrency` |
| Word the indicative price | Translate the keys of the `phil_currency_display` domain in your application, or place the parts of `FormattedIndicativePrice` in your own template |
| Word it in another language | Add `translations/phil_currency_display.<locale>.yaml` with the keys of the English file |
| Draw the menu otherwise | Override `@PhilCurrencyDisplay/menu.html.twig` in `templates/bundles/PhilCurrencyDisplayBundle/`, or write your own form from `currency_menu()` |
| Read the rates from your own source in the bundle | Name your `ReferenceRateSource` service in `source_service` |
