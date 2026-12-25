<!-- phil-dev source-sha256=81a11422d6c4377536c2174835eabf0f3bd53f38f8849c1fd3fa4766f4abef34 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/related-content` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Sécurité

- Un calcul ne lit plus aucune épingle ni relation typée une fois la liste pleine, ni au-delà de `maxCandidates` d'entre
  elles : chacune était lue de la source avant que la liste soit coupée à `limit`, si bien qu'un élément aux milliers de
  relations coûtait autant de lectures. Ce que `SimilarItems` et `PairCounts` donnent au-delà de la limite demandée est
  omis aussi.
- `KeywordIndex` refuse un `broaderFactor` qui n'est pas un nombre : chaque score de l'index n'en était plus un.

### Modifié

- Les dépendances de développement prennent `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.
- Les dépendances de développement acceptent `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.2.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `Item` : un identifiant de 1 à 255 octets sans caractères de contrôle, des mots-clés et des termes génériques par
  index, comparés rognés, en minuscules et une seule fois, au plus 32 index et 200 mots-clés chacun, une date et une
  langue.
- `KeywordIndex` et `DateProximity`, derrière le port `Index` : les mots-clés partagés, les termes génériques partagés
  à un facteur, et les dates proches dans une fenêtre, chacun pondéré et identique dans les deux sens.
- `RelevanceRules` : les index, un seuil sous lequel rien n'est proposé, la limite, les candidats lus, les poids de la
  similarité et des comptes de paires, le compte minimum d'une paire, les éléments recalculés aussitôt, les candidats
  plus récents écartés sur demande ; `forContent()` sur `topics`, `authors`, `series` et la date.
- `Neighbourhood` : les voisins épinglés d'abord, puis les relations typées, puis les candidats notés au-dessus du
  seuil, du plus élevé au plus bas et par identifiant en cas d'égalité, chacun avec ses raisons, la plus forte d'abord ;
  les éléments non publiés et les autres langues écartés, chaque lecture bornée.
- `RelatedContent` : les voisins calculés à la publication et gardés, lus par `related()` sans calcul ; les éléments
  qui montraient un élément modifié et ses nouveaux voisins recalculés, un élément retiré sorti de chaque liste et ses
  comptes de paires oubliés, les éléments au-delà de la borne rendus dans `Recomputation::$deferred`.
- `RelatedSet`, `Recommendation` et `Reason` : les voisins gardés par raison, en tableau et inversement.
- Les relations typées pour les produits, `TypedRelation` et `RelationType` : accessoire, complément montré dans les
  deux sens, version supérieure.
- Les comptes de paires anonymes, `PairRecorder`, `Signal`, `PairCount` et `InMemoryPairCounts` : achetés ensemble et
  vus ensuite, comptés par paire de produits, jamais par personne, ignorés sous un compte minimum, oubliés avec un
  produit retiré.
- `TaxonomyExpander`, et les ports `ItemSource`, `Taxonomy`, `Pins`, `TypedRelations`, `SimilarItems` avec
  `Similarity`, `PairCounts` et `RelatedStore`, avec `InMemoryRelatedStore`.
- `Bridge\Publishing\PublishingListener` : les voisins calculés à partir de `PagePublished` et de `PageRetired` de
  phil/publishing.
- `InvalidItem` et `InvalidRule` sous `RelatedContentException`.
- Le banc d'essai `NeighbourhoodBench`, et la documentation dans `doc/` : l'installation, la notation, les produits,
  les points d'extension, les tests et la référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
