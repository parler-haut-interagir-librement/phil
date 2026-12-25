<!-- phil-dev source-sha256=7aa64c5372c3bc650364af9fcd1654c713eae9cdcff1547b44a11d9cf350b272 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/timezone-display-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.1.1-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-16

### Ajouté

- `PhilTimezoneDisplayBundle` et sa configuration `phil_timezone_display` : le fuseau du site, les styles de la date et
  de l'heure, le magasin, le compte et la proposition.
- Les fonctions Twig `phil_local_time()` et `phil_event_time()`, qui écrivent un élément `<time>` que réécrit le
  contrôleur `local-time` ; `phil_displayed_time()` pour un gabarit propre à l'application ; `phil_time_zone()`.
- `VisitorTimeZone` : le fuseau du compte, sinon de l'événement, sinon du site, lu une fois par requête et oublié entre
  les requêtes d'un worker.
- La proposition du fuseau du navigateur : `phil_time_zone_offer()`, son formulaire caché jusqu'à ce que le navigateur
  le remplisse, et `OfferController`, qui enregistre le fuseau ou retient le refus derrière un jeton CSRF et ne renvoie
  le visiteur que vers une page du site.
- `AccountTimeZoneStoreInterface`, son magasin Doctrine DBAL dans `phil_timezone_display_accounts`, ajouté au schéma de
  l'ORM, et son magasin en mémoire ; `CurrentAccountInterface` et le compte de l'utilisateur Symfony.
- L'export et l'effacement du fuseau d'un compte par phil/privacy-bundle.
- `TimezoneDisplayBundleExceptionInterface` et `InvalidTimeArgument`.
- Les catalogues `phil_timezone_display` en anglais et en français.
- La recette Flex : le bundle, sa configuration et sa route.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
