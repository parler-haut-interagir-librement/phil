<!-- phil-dev source-sha256=d39305ee3f86eef8366d77a6aea9d2c33854e2832b73ec0002c30124652f665c -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Lire les taux d'une autre source de référence | Implémentez `ReferenceRateSource`, qui donne les `ReferenceQuotes` les plus récentes au plus tard le jour demandé, ou lance `RateUnavailable` |
| Lire des taux sans devise de référence | Implémentez `ExchangeRates`, et passez-le à `IndicativePricing` |
| Fixer les taux vous-même | Passez vos `ReferenceQuotes` à `FixedRateSource` |
| Interroger une source une fois par jour | Enveloppez-la dans `DailyCachedRateSource`, avec votre pool de cache et votre horloge |
| Choisir les devises qu'un visiteur peut voir | Passez-les à `VisitorCurrency` |
| Formuler le prix indicatif | Traduisez les clés du domaine `phil_currency_display` dans votre application, ou placez les parties de `FormattedIndicativePrice` dans votre propre gabarit |
| Le formuler dans une autre langue | Ajoutez `translations/phil_currency_display.<locale>.yaml` avec les clés du fichier anglais |
| Dessiner le menu autrement | Remplacez `@PhilCurrencyDisplay/menu.html.twig` dans `templates/bundles/PhilCurrencyDisplayBundle/`, ou écrivez votre propre formulaire à partir de `currency_menu()` |
| Lire les taux de votre propre source dans le bundle | Nommez votre service `ReferenceRateSource` dans `source_service` |
