<!-- phil-dev source-sha256=e855b1b62aa2c459b0b05c84c9fad32fcba4c0ae3155d8c63893b176eef35e1d -->
# Utilisation

## Les taux

Un `ExchangeRate` dit combien d'unités d'une devise vaut une unité d'une autre un jour donné, selon une source. Il est
gardé comme rapport exact : `1.3316` devient 3329/2500, pour que son inverse soit exact et qu'une chaîne de taux ne
perde rien avant l'arrondi final.

```php
use Phil\CurrencyDisplay\ExchangeRate;
use Phil\Money\{Currency, Money};

$day = new DateTimeImmutable('2026-12-08', new DateTimeZone('UTC'));
$usdToCad = ExchangeRate::ofDecimal(Currency::of('USD'), Currency::of('CAD'), '1.3316', $day, 'Bank of Canada');

$cadToUsd = $usdToCad->inverse();                        // 2500/3329
$cadToUsd->convert(Money::ofDecimal('19.99', Currency::of('CAD')))->toDecimal(); // "15.01"
$cadToUsd->toDecimal(4);                                 // "0.7510"
```

Une conversion arrondit une seule fois, à la moitié loin de zéro, à la précision de la devise d'arrivée : deux
décimales pour le dollar, aucune pour le yen, trois pour le dinar bahreïni. Un taux décimal compte au plus 15 chiffres
avant et après son point ; une arithmétique qui sortirait de l'entier natif lance `ConversionOutOfRange` plutôt que de
devenir un flottant.

`then()` enchaîne deux taux : CAD → EUR puis EUR → USD donne CAD → USD. La chaîne a l'âge de son taux le plus ancien.

## Les sources

Une source donne les taux qu'elle publie pour un jour, chacun depuis sa devise de référence, en `ReferenceQuotes`.
`ReferenceRates` en tire n'importe quelle paire, croisée par la référence.

| Source | Référence | Ce qu'elle lit |
|---|---|---|
| `BankOfCanadaRateSource` | CAD | Le groupe Valet `FX_RATES_DAILY` sur les dix jours qui précèdent le jour demandé : une requête, le dernier jour ouvrable au plus tard ce jour-là. |
| `EuropeanCentralBankRateSource` | EUR | Le fichier des 90 derniers jours ; un jour plus ancien est indisponible. |
| `EuropeanCentralBankHistoryRateSource` | EUR | L'archive ZIP de tous les taux depuis le 4 janvier 1999, pour un jour plus ancien. |
| `FixedRateSource` | toute | Les cotes que l'application lui donne, pour chaque jour à partir de celui de leur observation. |

Les deux banques sont gratuites et sans clé ; chacune reçoit le client HTTP de Symfony. Une fin de semaine ou un jour
férié donne les taux du dernier jour ouvrable, avec la date de ce jour-là. La série d'une devise que les données CLDR
ne connaissent pas, ou sans valeur utilisable, est laissée de côté ; une réponse illisible, ou une erreur du serveur,
lance `RateUnavailable`.

L'historique de la Banque centrale européenne est un fichier CSV dans une archive ZIP d'environ 600 Kio : demandez-lui
un jour de plus de 90 jours, comme le jour d'une vieille commande, et le fichier des 90 derniers jours pour
aujourd'hui. L'archive est refusée quand elle dépasse 8 Mio ou contient autre chose qu'un seul fichier, et jamais plus
de 32 Mio n'en sont décompressés ; une devise marquée `N/A` un jour est laissée de côté ce jour-là.

`DailyCachedRateSource` place un pool de cache devant une source : les taux d'un jour passé sont gardés une semaine,
ceux d'aujourd'hui une heure, pour que les taux qu'une banque publie l'après-midi remplacent la réponse du matin. Son
nom distingue les sources dans le pool et ne contient que des lettres, des chiffres, `_` et `.`.

```php
use Phil\CurrencyDisplay\{DailyCachedRateSource, EuropeanCentralBankRateSource, ReferenceRates};

$rates = new ReferenceRates(new DailyCachedRateSource(
    new EuropeanCentralBankRateSource($httpClient),
    $cachePool,                       // Symfony\Contracts\Cache\CacheInterface
    $clock,                           // Psr\Clock\ClockInterface
    'ecb',
));
$rates->rate(Currency::of('CAD'), Currency::of('USD'), $clock->now());
```

## Le prix indicatif

`IndicativePricing` donne le prix indicatif d'un prix de vente dans la devise du visiteur, au taux du jour. Il donne
`null` — et la page montre le prix de la vente seul — quand les devises sont les mêmes, quand aucun taux n'est connu,
ou quand la conversion sort de l'entier natif.

```php
use Phil\CurrencyDisplay\IndicativePricing;

$pricing = new IndicativePricing($rates, $clock);
$price = $pricing->of(Money::ofDecimal('19.99', Currency::of('CAD')), Currency::of('USD'));

$price?->sale;        // 19.99 CAD, the only price charged
$price?->indicative;  // 15.01 USD
$price?->rate;        // with its date and source
```

## La devise du visiteur

`VisitorCurrency` garde les devises que l'application offre de montrer — au plus celles que sa source cote — et en
choisit une : le choix du visiteur s'il est offert, puis la devise de la région de sa locale (`en_US` donne USD,
`fr-FR` EUR), puis la devise de la vente. Une locale sans région, ou mal formée, ne nomme aucune devise.

```php
use Phil\CurrencyDisplay\VisitorCurrency;

$visitor = new VisitorCurrency(Currency::of('CAD'), Currency::of('USD'), Currency::of('EUR'));
$visitor->resolve($cookieValue, $request->getPreferredLanguage(), Currency::of('CAD'));
```

## L'écrire pour une locale

`IndicativePriceFormatter` écrit les deux montants, la date du taux et sa source avec ICU, en parties que le gabarit
formule lui-même : « environ 15,01 $ US, au taux de la Banque du Canada du 8 déc. 2026 ».

Quand les symboles des deux devises partagent leur signe — `$` et `$ US` en `fr_CA` —, chacun s'écrit avec un symbole
qui nomme son pays : celui de la locale s'il le fait, sinon celui de la langue de la locale (`$CA` en français), sinon
celui de l'anglais international (`US$`), sinon le code ISO.

| Locale | Vente | Indicatif |
|---|---|---|
| `fr_CA` | 19,99 $CA | 15,01 $ US |
| `en_US` | CA$19.99 | US$15.01 |
| `de_DE` | 19,99 CA$ | 15,01 US$ |
| `fr_CA`, un euro à côté d'un dollar | 19,99 $ | 13,68 € |

## Dans un gabarit

Avec le bundle, le filtre `indicative_price` donne la phrase du prix indicatif dans la langue de la page, ou une chaîne
vide quand il n'y en a aucun à montrer ; `|indicative_price('EUR')` demande une devise plutôt que celle du visiteur.

```twig
<p class="price">{{ product.price.toDecimal }} {{ product.price.currency }}</p>
<p class="indicative">{{ product.price|indicative_price }}</p>
```

| Langue | Phrase |
|---|---|
| Anglais | `about US$15.01 at the Bank of Canada rate of Dec 8, 2026` |
| Français | `environ 15,01 $US au taux du 8 déc. 2026 de la Banque du Canada` |

La devise du visiteur est son choix dans le menu, lu dans son témoin, puis la région de la première langue que demande
son navigateur (`Accept-Language`), puis la devise de la vente.

`{{ include('@PhilCurrencyDisplay/menu.html.twig') }}` écrit le menu des devises : un formulaire qui envoie le choix à
la route `phil_currency_display_choose` et revient à la page, sans JavaScript. `currency_menu()` en donne les données à
un gabarit de l'application : `currencies`, le nom de chaque devise offerte dans la langue de la page, par code, et
`selected`, le code que voit le visiteur. Le menu ne change que les prix indicatifs : le panier, la commande et le
paiement restent dans la devise de la vente.
