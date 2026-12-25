<!-- phil-dev source-sha256=786631b957d157be25a14a6b741ea596f613c5d4ac0559f09d067931f7fb0383 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/currency-display` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Sécurité

- Le type de document de le fichier de la Banque centrale européenne écrit en UTF-16 ou en UTF-32 est refusé aussi :
  il échappait au contrôle, qui cherche `<!DOCTYPE` dans les octets, et une entité de 100 ko nommée 5 000 fois donnait
  500 Mo de texte.

## 0.1.3-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.2-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `ExchangeRate` : un taux gardé comme rapport exact, lu d'une décimale d'au plus 15 chiffres de chaque côté de son
  point ; son inverse exact, une chaîne par une devise intermédiaire, une conversion arrondie une fois, à la moitié
  loin de zéro, à la précision de la devise d'arrivée, et le taux écrit en décimale.
- Les ports `ExchangeRates` et `ReferenceRateSource`, `ReferenceQuotes` et `ReferenceRates` : toute paire croisée par
  la devise de référence d'une source.
- `BankOfCanadaRateSource` : le groupe Valet `FX_RATES_DAILY`, le dernier jour ouvrable au plus tard le jour demandé.
- `EuropeanCentralBankRateSource` : les taux de référence des 90 derniers jours, lus sans DTD ni accès au réseau.
- `EuropeanCentralBankHistoryRateSource` : tous les taux de référence depuis 1999, par l'archive ZIP de son fichier
  CSV, refusée au-delà de 8 Mio, avec plus d'un fichier ou au-delà de 32 Mio décompressés.
- `FixedRateSource`, pour des taux fixés par l'application.
- `DailyCachedRateSource` : une réponse par jour dans un pool de cache, une semaine pour un jour passé, une heure pour
  aujourd'hui.
- `IndicativePricing` et `IndicativePrice` : le prix indicatif à côté du prix de la vente, ou rien.
- `VisitorCurrency` : le choix du visiteur, puis la région de sa locale, puis la devise de la vente ; `offers()` et
  `offered()` pour un menu.
- `IndicativePriceFormatter` et `FormattedIndicativePrice` : les deux montants, la date du taux et sa source écrits
  par ICU, deux dollars côte à côte nommés chacun par son pays.
- `CurrencyDisplayException`, `InvalidRate`, `RateUnavailable` et `ConversionOutOfRange`.
- `PhilCurrencyDisplayBundle` : la source de la configuration (Banque du Canada, Banque centrale européenne, son
  historique ou un service de l'application) mise en cache pour la journée, et les services `ExchangeRates`,
  `IndicativePricing`, `VisitorCurrency` et `IndicativePriceFormatter` ; sa recette Flex.
- Le filtre Twig `indicative_price` : le prix indicatif en une phrase dans la langue de la page, tirée des traductions
  du domaine `phil_currency_display`, en anglais et en français, qu'une application peut remplacer.
- Le menu des devises : `currency_menu()`, le gabarit `@PhilCurrencyDisplay/menu.html.twig` et
  `CurrencyChoiceController`, qui garde le choix un an dans un témoin et ne revient qu'à un chemin du site.
- Les cibles de fuzz `currency-display-rates`, `currency-display-sources` et `currency-display-return`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
