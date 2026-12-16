<!-- phil-dev source-sha256=1252795a2ae831f44b11fb59311ab57ce006cad8d4f661ba3a1ba9ae34f292a7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/qr-menu` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `phil/qr-code` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `Menu` : un menu dans une langue, toujours valide — identifiants de sections et d'articles uniques, chaque prix
  dans une seule devise, au plus 100 sections et 1000 articles — ; trouver les articles, en épuiser ou en masquer un
  avec `withAvailability()`, et `listed()`, le menu que lisent les clients.
- `MenuSection`, `MenuItem` et `Variant` : les titres, les articles avec leur description, leurs allergènes et leurs
  régimes, et les variantes d'un article, chacune à son prix avec `phil/money`.
- `Allergen`, les quatorze allergènes du règlement (UE) 1169/2011, qui couvrent ceux de Santé Canada ; `Diet`, six
  régimes, chacun un `RestrictedDiet` de schema.org ; `Availability` : disponible, épuisé ou masqué.
- `MenuJson` : la forme rangée d'un menu, stricte, les prix en chaînes décimales, chaque erreur avec sa place.
- `MenuHtml` : le menu en page lue dans l'ordre au clavier et au lecteur d'écran, sans script ; les articles épuisés
  nommés tels et marqués `isSoldOut` ; allergènes et régimes en toutes lettres.
- `Wording` : les mots autour des textes du menu, en anglais et en français, ou ceux de l'application.
- `MenuJsonLd` : le menu en `Menu` schema.org, échappé pour son élément de script.
- `Spot` : une table ou un comptoir sous un jeton tiré au hasard, et l'adresse de son menu.
- `MenuQr` : le code d'un emplacement, dessiné par `phil/qr-code`, et sa carte imprimée avec l'adresse en toutes
  lettres.
- `QrMenuException`, `InvalidMenu`, qui nomme la place, et `UnknownItem`.
- La cible de fuzz `qr-menu-json`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
