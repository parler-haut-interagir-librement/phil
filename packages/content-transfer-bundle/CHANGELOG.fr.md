<!-- phil-dev source-sha256=3438ea525bcff07a8ee63d9e98b67621edbc0a9d9b6aa20b65410174251224bd -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-transfer-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

**À la mise à niveau** : le premier passage de `phil:content-transfer:purge` efface tous les paquets de plus de 90
jours. Importez d'abord ceux dont vous avez encore besoin, ou montez `import.retention_days`.

### Ajouté

- L'aperçu et l'import avertissent quand un paquet exporté plus tard a déjà été importé du même site ;
  `ContentTransfers::newerExport()` le dit à l'application.
- L'aperçu et l'import disent combien d'éléments sont gardés tels quels, dont les liens ne sont pas vérifiés.
- `export.max_bytes` abaisse le budget de 64 Mio des fichiers médias d'un export.
- [Comment sauvegarder et restaurer les tables](doc/fr/storage.md#sauvegardes).

### Modifié

- **Rupture :** `ReceiptStoreInterface` reçoit `purge()` et `lastExportImported()` ; votre propre magasin les
  implémente.

### Sécurité

- La commande `phil:content-transfer:purge` efface les paquets et les reçus plus vieux que `import.retention_days`, 90
  jours par défaut : un paquet jamais importé gardait ses textes et ses fichiers sans fin. À planifier une fois par
  jour.
- Exige `phil/content-transfer` 0.2.1-alpha, sa dernière version de sécurité ; les versions plus anciennes ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-12-26

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilContentTransferBundle` et sa configuration `phil_content_transfer` : le magasin et sa connexion ; l'import, son
  site cible, ses règles, la garde des paquets après lui, ses limites HTTP et ses sites sources ; l'export, son site
  source, son origine, ses jetons et sa profondeur maximale. Une valeur fautive arrête la construction du conteneur,
  comme un import sans site cible ou un export sans site source.
- `DbalIdentityMap` : la table des correspondances de `phil/content-transfer` dans une table Doctrine DBAL dont la clé
  est le site source, le genre et l'identifiant, identifiants comparés octet par octet sur MySQL et MariaDB ; une ligne
  écrite entre-temps par un autre import est mise à jour, dans une transaction imbriquée qui garde vivante celle de
  l'application.
- `Receipt`, `ReceiptStoreInterface`, `DbalReceiptStore` et `InMemoryReceiptStore` : chaque paquet reçu, avec son
  origine, la source d'où il a été tiré, son SHA-256, ses instants, son nombre d'éléments et, une fois importé, le
  nombre de chaque action et des liens restés ; son document gardé jusqu'à l'import. Les lignes que le bundle n'a pas
  écrites sont refusées par `StoredReceiptUnreadable`.
- `ContentTransferTables` et `ContentTransferSchemaListener` : les deux tables décrites une fois et ajoutées au schéma
  que l'ORM génère pour leur connexion.
- `ContentTransfers` : un paquet reçu lu sans confiance et vérifié contre le site attendu (`ForeignPackage`), son
  aperçu, et son import selon les règles configurées ou d'autres, le paquet libéré ensuite sauf s'il est gardé
  (`ReceiptNotFound`).
- `PackagePuller` et `PackageSource` : le paquet des éléments choisis tiré d'un site source configuré par
  phil/safe-http, avec son jeton porteur ; une source inconnue, une réponse autre que 200, un corps qui n'est pas du
  JSON ou qui est coupé à la limite sont refusés par `PullFailed`.
- `ExportController` et la route `phil_content_transfer_export` : l'export du site source derrière des jetons porteurs
  de 32 octets ou plus, comparés en temps constant, jusqu'à une profondeur que la configuration borne ; `401` et `400`
  sinon.
- Les commandes `phil:content-transfer:pull`, `phil:content-transfer:receive` et `phil:content-transfer:import`, avec
  `--dry-run` pour prévisualiser.
- La recette Flex `recipe/0.1` : le bundle inscrit et sa configuration avec l'import actif.
- La suite d'intégration sur MySQL 8.4 et PostgreSQL 17 : identifiants distincts par la casse et l'accent, un paquet de
  plusieurs mégaoctets gardé entier, un transfert importé puis reçu de nouveau en mises à jour.
- La documentation dans `doc/` : installation, configuration, transferts, stockage, points d'extension, tests et
  référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.
- Exige `phil/safe-http` 0.5, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Exige `symfony/http-foundation` et `symfony/routing` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

- Le jeton d'une source n'est plus envoyé en clair. L'export d'une source est une adresse `https` : la configuration
  refuse `http`, et `PackagePuller` le vérifie de nouveau juste avant l'envoi, par `PullFailed`, sauf pour `localhost`
  et les noms sous `.localhost` d'une source avec `allow_localhost`, qui ne traversent aucun réseau (audit P-25).
- Deux identifiants qui diffèrent par des espaces finaux sont deux éléments. Sur MySQL et MariaDB, `utf8mb4_bin`
  complète par des espaces, si bien qu'importer `42 ` mettait à jour, ou reliait, l'enregistrement importé pour `42` :
  les identifiants prennent `utf8mb4_0900_bin` sur MySQL et `utf8mb4_nopad_bin` sur MariaDB. `DbalIdentityMap` compare
  chaque identifiant octet par octet quelle que soit la collation, n'oublie jamais la ligne d'un autre élément, et
  refuse par `IdentityCollision` un élément qu'une table encore en `utf8mb4_bin` ne peut pas garder à côté d'un autre
  (audit P-65). Lancez `doctrine:migrations:diff` ; le [stockage](doc/fr/storage.md#migrer-depuis-01) dit comment
  trouver les éléments qu'une table qui complète a pu confondre.
- L'export répond `400` à un paquet dont les fichiers médias dépassent 64 Mio en base 64, comptés avant la lecture de
  chaque fichier, au lieu de remplir la mémoire du site source (audit P-54). Le `SourceSiteInterface` de l'application
  prend le nouveau `$maxBytes` de `phil/content-transfer`.
