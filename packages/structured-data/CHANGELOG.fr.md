<!-- phil-dev source-sha256=a8ed84ba9388678871ab35103bfc9609a8ecde69a85bff0bdef837ea8c9a723f -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/structured-data` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Sécurité

- `ApprovedRevision::of()`, avec les contrats `Revisioned` et `Approvable` : les données structurées d'une fiche sont
  tirées de sa révision approuvée, jamais d'un brouillon, ni d'une révision qui se dit non approuvée même quand la
  fiche la remet comme approuvée. Une fiche jamais approuvée n'en a aucune.

### Ajouté

- `MonetaryAmount::of()` et `ShippingConditions::of()` ; `ShippingConditions::freeFrom()` donne les deux conditions
  d'une livraison gratuite à partir d'un seuil, la tranche du bas finissant une plus petite unité de la devise sous le
  seuil (74.99 sous 75), pour qu'une commande d'exactement le seuil soit livrée gratuitement dans le balisage comme à
  la caisse.
- Le `Validator` vérifie qu'un `minValue` ne dépasse pas le `maxValue` du même nœud (`invalid-range`), et qu'une
  `currency` est un code ISO 4217, comme l'était `priceCurrency`.
- Des règles pour `ShippingService`, `ShippingConditions` et `MonetaryAmount`, tirées du guide de Google sur les
  politiques de livraison.
- `TypeRules::$documentation` et `Issue::$documentation` : une règle tirée de Google nomme sa page, et chaque problème
  qu'elle soulève la porte, dans `toArray()` aussi.

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les règles des types que Google affiche en résultats enrichis suivent ses exigences : un `Article` n'a besoin de
  rien et devrait avoir un `headline` ; une `SoftwareApplication` a besoin d'`offers` et de l'une de
  `aggregateRating`, `review` ; une `Offer` a besoin de l'une de `price`, `priceSpecification` ; un `Event` devrait
  avoir `eventAttendanceMode` et `performer` ; un `Product`, son `gtin` ; un `LocalBusiness`, son `priceRange` ; une
  `ImageObject`, ses `acquireLicensePage`, `creditText` et `copyrightNotice`.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.1-alpha - 2026-11-11

### Sécurité

- Le `Validator` lit une propriété d'adresse (`url`, `sameAs`, `image`…) par `phil/url`, comme la lit un navigateur, et
  non plus par `parse_url()`, qui prenait un nom d'utilisateur pour un hôte : `https://example.com@evil.example/`, qui
  mène à evil.example, passait pour valide. Une adresse avec un nom d'utilisateur ou un mot de passe, ou dont l'hôte est
  une adresse IP (`https://127.0.0.1/`, `https://2130706433/`), un nom simple, une étiquette vide
  (`https://example..com/`) ou un échappement (`https://%zz.example/`), ou avec le port 0, est désormais une erreur
  `invalid-url`.

### Ajouté

- Le `allowLocalhost` du `Validator`, `false` par défaut, gardé par `withRules()` : `true`, en développement et en
  test, rend valide une adresse sur `localhost` ou sous `.localhost` ; une adresse IP reste une `invalid-url`.
- `Schema::allowLocalhost()`, pour les fabriques : `true`, une fois en développement et en test, permet aux nœuds
  construits ensuite de contenir une adresse sur `localhost` ou sous `.localhost`.

### Modifié

- Le paquet exige `phil/url` 0.1.3.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Node` : un nœud schema.org immuable avec ses types, son `@id` et ses propriétés — textes, nombres, booléens, dates
  écrites en ISO 8601, enums adossées écrites par leurs valeurs, chaînes de langue, références, nœuds imbriqués et
  listes de ceux-ci —, ses termes et ses identifiants vérifiés, sur 32 niveaux au plus ; `Node::fromArray()` lit les
  données schema.org telles que les décode JSON-LD ; `mergedWith()` fusionne deux nœuds d'une même chose.
- `Reference`, `LanguageString`, `LanguageTag` (étiquettes BCP 47, les locales avec soulignés lues aussi) et `Id`, dont
  `Id::of()` fait des identifiants stables d'une adresse et d'un fragment ; `InvalidStructuredData`.
- `Graph` : les nœuds d'une page, fusionnés par `@id` là où se trouve le premier, les nœuds imbriqués avec un `@id`
  remontés au sommet et remplacés par des références, la langue de ses textes écrite dans son contexte, 10 000 nœuds au
  plus.
- Les fabriques de `Thing`, `WebSite` (avec sa `SearchAction`), `WebPage`, `BreadcrumbList`, `Organization`,
  `LocalBusiness`, `Person`, `Event`, `Place`, `PostalAddress`, `Product`, `Offer`, `Book`, `CreativeWork`, `Article`,
  `SoftwareSourceCode`, `SoftwareApplication`, `FAQPage` et `ImageObject`, avec les enums `EventStatus`,
  `EventAttendanceMode`, `ItemAvailability` et `BookFormat`.
- `JsonLd` : le JSON-LD d'un graphe, et son unique élément script avec le nonce d'une politique de sécurité du contenu,
  que ses données ne peuvent pas fermer.
- `Validator`, `Rules`, `TypeRules`, `Report`, `Issue` et `Severity` : les propriétés requises et recommandées de
  chaque type et de ses parents, les dates, les adresses, les devises et les langues vérifiées, les références à des
  nœuds manquants et les nœuds sans type signalés.
- `Schema` : les fabriques de `Article`, `Product`, `Offer`, `Event`, `Place`, `PostalAddress`, `Organization`,
  `Person`, `WebSite`, `WebPage`, `BreadcrumbList` et `ImageObject`, chaque nœud vérifié aussitôt par le validateur et
  refusé avec ses erreurs.
- `JsonLdReader` et `Extraction` : les éléments JSON-LD d'une page relus en un seul graphe, bornés pour des pages
  écrites par n'importe qui, avec une cible de fuzz.
- `NodeCollector`, le port où les parties d'une application versent les nœuds d'une page.
- Un banc d'essai de l'assemblage et de l'écriture du graphe d'une page.
- La documentation dans `doc/`, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
