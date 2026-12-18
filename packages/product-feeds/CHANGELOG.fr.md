<!-- phil-dev source-sha256=9746549104770e9f7c2c76e1abef69f493bfa6f510f32d9abbb3d0cf27ffc52e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/product-feeds` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Exige `phil/money` 0.2 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- `FeedItem` : un produit ou une variante dans les champs de la spécification des données produit — identifiant,
  titre, description, lien, image et jusqu'à dix images supplémentaires, disponibilité et sa date, prix, prix soldé et
  `SalePeriod`, `Condition`, marque, GTIN, MPN, groupe d'articles, couleur, taille, matière, motif, type de produit,
  catégorie de produit, groupe d'âge, genre, frais de livraison, poids d'expédition en grammes, lot, ensemble, cinq
  étiquettes personnalisées —, chacun vérifié à la création de l'article : du texte en UTF-8, débarrassé de ce que XML
  ne peut contenir et borné en caractères, des identifiants en ASCII visible, un GTIN de 8, 12, 13 ou 14 chiffres, pas
  tous des zéros, dont le chiffre de contrôle est juste, des prix de `phil/money` avec un prix soldé inférieur au prix
  dans sa devise, des adresses de `phil/url`, une centaine de frais de livraison au plus ; `hasIdentifier()`, et
  `identifier_exists` écrit `no` sans GTIN ni MPN.
- `Availability` (`InStock`, `OutOfStock`, `Preorder`, `Backorder`, `takesADate()`), `Condition` (`New`,
  `Refurbished`, `Used`), `AgeGroup` (`Newborn`, `Infant`, `Toddler`, `Kids`, `Adult`) et `Gender` (`Male`, `Female`,
  `Unisex`).
- `Shipping` : ce que coûte la livraison d'un article vers un pays, par un service ou par n'importe lequel — un pays
  ISO 3166-1 alpha-2, un prix non négatif, un nom de service sans deux-points ni virgule.
- `FeedChannel` : le titre, le lien et la description du flux.
- `FeedFormat` : `Xml`, RSS 2.0 avec l'espace de noms `g:`, chaque frais de livraison un élément de sous-champs, par
  `Serializer\RssSerializer`, et `Tsv`, une ligne d'en-tête puis une ligne par article, les frais de livraison écrits
  `country:region:service:price`, par `Serializer\TsvSerializer` ; l'extension et le type de média de chaque format.
- `FeedPublisher` : les articles d'un `Contract\ProductSource` écrits un à la fois dans un fichier temporaire à côté du
  flux, puis renommé par-dessus, en mémoire constante ; le fichier précédent gardé et le temporaire retiré à tout
  échec ; un maximum d'articles, un million par défaut ; `PublishedFeed` avec le chemin, les articles et les octets.
- `Contract\FeedSerializer`, pour un autre format.
- `Exception\ProductFeedException`, implémentée par `InvalidFeedItem` et `FeedNotWritten`.
- La cible de fuzz `feed-item` et le banc d'essai `FeedPublisherBench`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
