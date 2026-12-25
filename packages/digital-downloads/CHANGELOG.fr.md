<!-- phil-dev source-sha256=0c4a0be824fff0dd4db750c80258b63491c7ad555f3a94bd2a9112ba2ccbc049 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/digital-downloads` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Ajouté

- `Downloads::restoreOrder()` : les droits d'une commande redonnés quand le remboursement qui les a révoqués échoue, ou
  quand la commande est payée de nouveau.
- `Downloads::drawSecret()` et `openPage()`, les deux moitiés d'`issuePage()` : une application envoie l'adresse de la
  nouvelle page avant de mettre fin à la précédente.
- `Downloads::stampedName()` : un nom vérifié avant `grant()`.
- `Giveaways::withdraw()` : une demande oubliée quand son lien n'a pas pu être envoyé.

### Modifié

- **Rupture.** `Contract\EntitlementStore` a une nouvelle méthode, `restore(string $id): void` : un magasin de votre cru
  l'ajoute. Les tables ne changent pas.
- **Rupture.** `grant()` lève `InvalidDownload`, et non plus l'`InvalidMark` de `phil/pdf-watermark`, pour un nom qui ne
  peut pas être imprimé, et refuse aussi un nom trop long pour la ligne une fois la commande à côté.

### Corrigé

- Un achat dont le nom ou l'adresse dépasse les 200 caractères de la marque n'était jamais livré, chaque téléchargement
  échouant : son PDF porte la commande seule.
- `revokeOrder()` rend les droits révoqués, avec la date que garde le magasin ; elle les rendait tels qu'ils étaient
  avant.

## 0.2.1-alpha - 2026-12-22

### Modifié

- Exige `phil/pdf-watermark` 0.2, la version mineure publiée le 2026-12-18, et aucune plus ancienne.

## 0.3.0-alpha - 2026-12-18

### Ajouté

- `Doctrine\KeyMigration` et `Doctrine\KeyPlan` : les droits que la 0.1 gardait sous l'adresse entièrement en
  minuscules déplacés vers l'adresse que la boutique a reçue pour leur commande, en une transaction ; une clé dont les
  commandes donnent deux adresses est partagée par deux boîtes, refusée et listée ; un droit dont la commande ne donne
  aucune adresse de sa clé reste où il est.

## 0.2.0-alpha - 2026-12-16

### Sécurité

- `Email::normalize()` ne met en minuscules que le domaine d'une adresse et garde la casse de sa partie locale, qui peut
  distinguer deux boîtes (RFC 5321, section 2.4) : `Zoe@example.org` et `zoe@example.org` ne partagent plus une page de
  téléchargement, ni une commande de `Giveaways::orderOf()`. Les droits, pages et demandes enregistrés avant l'étaient
  sous l'adresse tout en minuscules : un acheteur dont la partie locale porte des majuscules ne les trouve plus sur la
  page de cette adresse. Avant de les déplacer vers l'adresse telle que la boutique l'a reçue, ou d'émettre une page de
  nouveau, vérifiez que deux boîtes de la boutique ne partagent pas la clé en minuscules.
- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.

## 0.1.1-alpha - 2026-12-15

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

## 0.1.0-alpha - 2026-12-11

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
