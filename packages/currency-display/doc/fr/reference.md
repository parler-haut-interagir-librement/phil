<!-- phil-dev source-sha256=48385172fcb83bb2f1c1369340529d8347d1831a5cb78664063479ae37e8a5a3 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `ExchangeRate` | Combien d'unités d'une devise vaut une unité d'une autre un jour donné, en rapport exact, avec sa source. |
| `ExchangeRates` | Le port derrière lequel se lit le taux entre deux devises un jour donné. |
| `ReferenceRates` | Les taux d'une source de référence, toute paire croisée par sa devise de référence. |
| `ReferenceRateSource` | Le port derrière lequel une source donne ses taux d'un jour. |
| `ReferenceQuotes` | Les taux qu'une source publie pour un jour, chacun depuis sa devise de référence. |
| `BankOfCanadaRateSource` | Les taux quotidiens de la Banque du Canada, par son API Valet. |
| `EuropeanCentralBankRateSource` | Les taux de référence de l'euro de la Banque centrale européenne, par son fichier des 90 derniers jours. |
| `EuropeanCentralBankHistoryRateSource` | Tous les taux de référence de l'euro de la Banque centrale européenne depuis 1999, par l'archive ZIP de son fichier CSV. |
| `FixedRateSource` | Des taux fixés par l'application, les mêmes chaque jour à partir de celui de leur observation. |
| `DailyCachedRateSource` | Une source interrogée une fois par jour, sa réponse gardée dans un pool de cache. |
| `IndicativePricing` | Le prix indicatif d'un prix de vente dans la devise du visiteur, au taux du jour. |
| `IndicativePrice` | Le prix de la vente, le prix indicatif et le taux entre les deux. |
| `VisitorCurrency` | La devise à montrer à un visiteur, parmi celles offertes. |
| `IndicativePriceFormatter` | Écrit un prix indicatif pour une locale, avec des symboles sans ambiguïté. |
| `FormattedIndicativePrice` | Les deux montants, la date du taux et sa source, écrits pour une locale. |
| `PhilCurrencyDisplayBundle` | Le bundle Symfony : la source mise en cache, les services, le filtre et le menu. |
| `Twig\CurrencyDisplayExtension` | Déclare le filtre `indicative_price` et la fonction `currency_menu()`. |
| `Twig\CurrencyDisplayRuntime` | Formule le prix indicatif pour le visiteur de la requête, et donne le menu. |
| `Twig\CurrencyMenu` | Les devises offertes par code avec leur nom, et celle que voit le visiteur. |
| `Http\CurrencyChoiceController` | Garde le choix du menu dans un témoin et revient à une page du site. |
| `Exception\CurrencyDisplayException` | Toute exception que lance la bibliothèque. |
| `Exception\InvalidRate` | Un taux qui ne peut pas en être un, ou appliqué à une autre devise. |
| `Exception\RateUnavailable` | Aucun taux à montrer : non coté, rien au plus tard le jour demandé, ou pas de réponse. |
| `Exception\ConversionOutOfRange` | Une arithmétique exacte qui sort de l'entier natif. |
