<!-- phil-dev source-sha256=bf6a33f15d75033b75f5e73cc31277507a4669da209ae7cdfa125558a7f1d57c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/open-data` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Sécurité

- `OpenData::publish()` compare un agrégat à ses versions encore publiées : un compte montré dans un fichier et
  supprimé dans l'autre ne trahit plus un petit compte. Le même tableau supprime les mêmes comptes, quel que soit
  l'ordre de ses lignes. Quand rien d'autre ne peut cacher un petit compte, la version est refusée avec
  `PublicationRefused`, jusqu'au retrait de l'antérieure. Quand le seuil a monté, les versions qui montrent un compte
  devenu trop petit, inchangé dans la nouvelle, sont retirées par la publication elle-même. Voir
  [Agrégats de renseignements personnels](doc/fr/usage.md#agrégats-de-renseignements-personnels). Les versions déjà
  publiées ne sont pas revérifiées : comparez-les, et retirez celles qui ne diffèrent que par leurs cellules vides.

### Ajouté

- `EarlierCounts` et le troisième argument de `SmallCellSuppression::apply()`, les versions à comparer ; `Csv::read()`
  relit un fichier du paquet.
- `Version::$withdrew` : les jours des versions que sa publication a retirées. La raison est dans l'historique, avec
  chacune d'elles.

### Modifié

- `Contract\VersionStore::add()` prend un second argument, les copies retirées à écrire dans la même transaction que la
  version : un magasin de l'application l'ajoute à sa signature, et garde `Version::$withdrew`.

## 0.1.1-alpha - 2026-12-26

### Sécurité

- Une cellule CSV qui commence par un saut de ligne, ou par l'un des signes `=`, `+`, `-` et `@` en pleine largeur,
  que certains tableurs lisent comme ceux de l'ASCII, est écrite après une apostrophe elle aussi : elle pouvait
  s'exécuter comme une formule.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `Dataset` : un jeu de faits (`nonPersonal()`), ou un agrégat de renseignements personnels (`aggregate()`) de
  dimensions et d'un compte entier, qui nomme sa ligne du registre des anonymisations et son seuil, 5 par défaut et
  jamais moins de 3.
- `Field` et `FieldType` : les colonnes du Table Schema, chaque cellule vérifiée selon son type (texte, entier, nombre,
  booléen, date).
- `OpenData` : `publish()` écrit la version d'un jour, jamais réécrite, jamais dans l'avenir, toujours après la
  dernière ; un agrégat seulement tant que sa ligne du registre est anonymisée, ses lignes uniques par leurs
  dimensions. `review()` retire chaque agrégat dont la ligne n'est pas anonymisée, réévaluation due comprise sauf si
  `withdrawWhenOverdue` vaut `false` ; `withdraw()` à la main. Une version retirée perd son CSV et garde son jour, sa
  taille, ses lignes et son SHA-256. `version()`, `history()` et `published()` pour les fichiers, les pages et le
  catalogue.
- `SmallCellSuppression` : comptes de 1 au seuil moins un supprimés, puis la suppression complémentaire dans chaque
  rangée du tableau ; zéros gardés.
- `Csv` : RFC 4180, UTF-8, CRLF, les cellules texte qu'un tableur exécuterait comme formule derrière une apostrophe.
- `DataPackage` (Frictionless Data Package 2.0, SHA-256 du fichier), `DcatCatalog` (DCAT 3 en JSON-LD) et
  `SchemaOrgDataset` (un nœud de phil/structured-data) ; `AbsoluteUrl` vérifie les adresses vers lesquelles ils
  pointent.
- `Licence`, `Source`, `AnonymizationStatus`, `Version`, `PublishedDataset` et `Withdrawal`.
- `Contract\VersionStore`, `Contract\AnonymizationStatuses` et `Contract\DatasetUrls` ; `InMemoryVersionStore` et
  `InMemoryAnonymizationStatuses`.
- `OpenDataException`, `InvalidOpenData` et `PublicationRefused`.
- La cible de fuzz `open-data-csv`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
