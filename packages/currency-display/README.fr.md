<!-- phil-dev source-sha256=ab9c91f2a3697f77163acf3255b96fb6348cf9ae9c31144a25d084377b0772b5 -->
# phil/currency-display

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/currency-display/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/currency-display)

**Affiche un prix dans la devise du visiteur.**

phil/currency-display est une bibliothèque PHP, avec un bundle Symfony qui la met dans les gabarits.

Une boutique vend dans sa propre devise ; un visiteur d'ailleurs aimerait savoir ce que vaut un prix dans la sienne.
Cette bibliothèque montre ce prix, marqué comme approximatif et daté par le taux qui l'a converti, à côté du prix de
la vente, qui reste le seul facturé. Vendre dans une autre devise est l'affaire d'un canal à part, avec ses propres
prix : rien ici ne convertit une commande, un panier ou un paiement.

Les taux viennent d'une source officielle et gratuite derrière un port — la Banque du Canada ou la Banque centrale
européenne —, interrogée une fois par jour à travers un cache. Un taux est un rapport exact, jamais un flottant, et
une conversion arrondit une seule fois à la précision de la devise d'arrivée, sans arrondi « psychologique » à ,99.
Quand deux dollars se côtoient, chacun s'écrit avec un symbole qui nomme son pays : `$CA` et `$ US` en français du
Canada, `CA$` et `US$` en anglais des États-Unis.

Dans une application Symfony, le bundle formule le prix indicatif en une phrase dans la langue de la page par le
filtre Twig `indicative_price` — « environ 15,01 $US au taux du 8 déc. 2026 de la Banque du Canada », ou en anglais
`about US$15.01 at the Bank of Canada rate of Dec 8, 2026` — et offre au visiteur un menu des devises dont un témoin
garde le choix.

## État

| Partie | État |
|---|---|
| `ExchangeRate` : un rapport exact, son inverse, une chaîne par une devise de référence, une conversion arrondie une fois | Implémenté |
| `ReferenceQuotes` et `ReferenceRates` : toute paire croisée par la devise de référence de la source | Implémenté |
| Les taux quotidiens de la Banque du Canada (Valet), le dernier jour ouvrable au plus tard le jour demandé | Implémenté |
| Les taux de référence de la Banque centrale européenne (90 derniers jours) | Implémenté |
| Tout l'historique de la Banque centrale européenne, depuis 1999, par son archive ZIP | Implémenté |
| Des taux fixés par l'application | Implémenté |
| Un cache d'une réponse par jour, une heure pour aujourd'hui | Implémenté |
| `IndicativePricing` : le prix indicatif, ou rien plutôt qu'une page en échec | Implémenté |
| `VisitorCurrency` : le choix du visiteur, puis la région de sa locale, puis la devise de la vente | Implémenté |
| `IndicativePriceFormatter` : les deux montants, la date du taux et sa source, avec des symboles de dollar sans ambiguïté | Implémenté |
| Un bundle Symfony : configuration, source mise en cache, services `VisitorCurrency` et `IndicativePricing` | Implémenté |
| Le filtre Twig `indicative_price`, ses phrases en anglais et en français, remplaçables | Implémenté |
| Le menu des devises : un formulaire sans JavaScript, le choix gardé dans un témoin | Implémenté |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation de la bibliothèque ou du bundle. |
| [Configuration](doc/fr/configuration.md) | Les options du bundle, le filtre, le menu et leurs phrases. |
| [Utilisation](doc/fr/usage.md) | Les taux et les sources, le prix indicatif, la devise du visiteur et son écriture pour une locale. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et ses cibles de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/currency-display
```

```php
use Phil\CurrencyDisplay\{BankOfCanadaRateSource, DailyCachedRateSource, IndicativePriceFormatter};
use Phil\CurrencyDisplay\{IndicativePricing, ReferenceRates, VisitorCurrency};
use Phil\Money\{Currency, Money};

$source = new DailyCachedRateSource(new BankOfCanadaRateSource($httpClient), $cache, $clock, 'bank_of_canada');
$pricing = new IndicativePricing(new ReferenceRates($source), $clock);

$sale = Money::ofDecimal('19.99', Currency::of('CAD'));
$shown = new VisitorCurrency(Currency::of('CAD'), Currency::of('USD'), Currency::of('EUR'))
    ->resolve($chosenCode, 'en_US', $sale->currency);                    // USD

$price = $pricing->of($sale, $shown);                                    // null in CAD, or without a rate
$text = new IndicativePriceFormatter()->format($price, 'en_US');
// $text->sale "CA$19.99", $text->indicative "US$15.01", $text->rateDate "Dec 8, 2026", $text->source "Bank of Canada"
```

Dans une application Symfony, le bundle enregistré et la route de son menu importée :

```twig
<p>{{ product.price.toDecimal }} {{ product.price.currency }} <small>{{ product.price|indicative_price }}</small></p>
{{ include('@PhilCurrencyDisplay/menu.html.twig') }}
```

## Prérequis

PHP 8.5 ou une version plus récente, avec l'extension `intl`, qui écrit les montants et les dates, les extensions
`dom` et `libxml`, qui lisent le XML de la Banque centrale européenne, et l'extension `zip`, qui ouvre son
historique.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
