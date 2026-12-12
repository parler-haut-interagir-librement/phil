<!-- phil-dev source-sha256=da7bf9505d6d3be42ba5920d27ac9537e2c79e23b92aa477a517318ddcde9aac -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/digital-downloads` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Ajouté

- `Giveaways` : un produit marqué `free` donné contre une adresse par double inscription. `request()` garde le SHA-256
  d'un secret de 256 bits pour le lien de confirmation, et n'envoie rien pour la même adresse et le même produit en
  moins d'une minute ; `claim()` montre ce que donne un lien valide ; `confirm()` accorde une fois, sous la commande
  `orderOf()` de l'adresse, tant que le lien fonctionne (un jour par défaut, de 10 minutes à 7 jours) ; `purge()`
  retire les demandes jamais confirmées.
- `Claim`, `Contract\ClaimStore`, `Memory\InMemoryClaimStore` et `Doctrine\DbalClaimStore`, avec la table
  `phil_download_claims` ajoutée par `DownloadTables::configure()`, et le test abstrait `ClaimStoreContract`.
- `Product::$free`.

### Modifié

- Le marquage des PDF d'un produit dépend de la façon dont il est remis : `watermark` vaut `null` par défaut, ce qui
  marque les produits gratuits et laisse les produits vendus sans marque, comme avant ; `true` ou `false` décide encore
  pour le produit.

## 0.1.0-alpha - 2026-12-09

### Ajouté

- `Product`, `File` et `Format` : les fichiers d'un produit, chacun en un ou plusieurs formats, à une version ; un
  fichier révisé, retiré, ou réservé aux acheteurs suivants ; les identifiants, adresses, titres, clés, types de média
  et noms de fichier vérifiés.
- `Entitlement` : les fichiers qu'une vente accorde, fixés à l'achat ; un fichier retiré plus tard reste, un fichier
  ajouté plus tard va aux acheteurs précédents sauf s'il est réservé aux acheteurs suivants.
- `Downloads::grant()` et `revokeOrder()`, tous deux idempotents : un droit par commande et produit, révoqué une fois.
- La page de téléchargement : `issuePage()` rend un secret de 256 bits, dont seul le SHA-256 est gardé, et met fin à la
  page précédente ; `shelf()` liste les achats de l'adresse, du plus récent au plus ancien, sans les révoqués.
- Les liens : `link()` signe l'adresse de la route avec `UriSigner` pour 15 minutes par défaut, de 1 minute à 1 jour ;
  `deliver()` vérifie la signature, l'échéance et l'achat de nouveau, et lève `DownloadRefused` sinon.
- Les PDF d'un produit avec `watermark: true` livrés avec une marque, le nom ou l'adresse de l'acheteur et le numéro de
  commande, apposée par `FileContents` au moyen de `phil/pdf-watermark` ; `Delivery::cacheKey()` pour la mettre en
  cache. Un PDF qui ne peut être marqué, illisible ou chiffré, lève `UnreadablePdf` plutôt que d'être livré sans
  marque ; un format est un PDF par son type de média, `application/pdf` ou `application/x-pdf`, ou par l'extension
  `.pdf` de son nom de fichier.
- `owners()`, les adresses qui ont un produit, pour leur annoncer une nouvelle version.
- `Contract\Catalog`, `Contract\EntitlementStore` et `Contract\FileReader` ; `InMemoryCatalog`,
  `InMemoryEntitlementStore`, `DbalEntitlementStore` et `DownloadTables`, binaires sur MySQL et MariaDB.
- `Exception\DownloadsException`, `InvalidDownload` et `DownloadRefused`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
