<!-- phil-dev source-sha256=2784377f0f214f042c77d086810324e9fa823a6148f6cf88385b1aeb9ab721ad -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-transfer` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- L'aperçu ne vérifie pas les liens d'un élément gardé ou relié : [la documentation](doc/fr/transfers.md) le dit.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Un fichier partagé par plusieurs éléments n'est haché qu'une fois : un petit paquet ne peut plus occuper le serveur.

## 0.2.0-alpha - 2026-12-18

### Modifié

- `SourceSiteInterface::bytesOf()` prend `$maxBytes`, la taille que le fichier déclare, et ne lit pas au-delà : une
  implémentation ajoute le paramètre et lit un flux par `stream_get_contents($stream, $maxBytes)`, jamais un fichier
  entier.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Un export ne remplit plus la mémoire du site source de ses fichiers médias. `Exporter::export()` prend un budget
  d'octets, `$maxBytes`, 64 Mio par défaut et au plus : chaque fichier média est compté en base 64, tel que le document
  le porte, avant d'être lu, et n'est pas lu au-delà de sa taille déclarée ; un export qui dépasse le budget, ou un site
  source qui donne plus d'octets que demandé, est refusé par `InvalidTransfer`. Les octets communs à plusieurs fichiers
  sont lus une fois. `PackageJson::encode()` refuse un document plus grand que ce que son lecteur lit, 64 Mio par
  défaut (audit P-54).

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `Exporter`, sur le site source : un paquet bâti à partir de racines, les références suivies sur une profondeur de 0
  à 10, 3 par défaut, chaque élément une fois, avec les octets des fichiers médias ; de 1 à 10 000 éléments.
- `TransferPackage`, dont les parties s'accordent : des éléments chacun une fois, des racines parmi eux, des adresses
  sur le site source et tenues par un seul élément, des octets conformes à la taille et au SHA-256 de chaque fichier
  média et aucun qui ne soit déclaré.
- `PackageJson`, le paquet en un seul document JSON, format `phil-content-transfer` version 1, médias en base 64 ; lu
  sans confiance, 64 Mio au plus par défaut et imbriqué sur 21 niveaux au plus, avec `InvalidPackage`.
- `Item`, `ItemRef` et `MediaFile` : des champs tels que JSON les porte, imbriqués sur 16 niveaux au plus ; mille
  références au plus, chacune une fois ; une adresse ; le nom, le type de média, la taille et le SHA-256 d'un fichier.
- `Origin`, le site source : un identifiant et d'une à huit adresses de base lues par phil/url ; `keyOf()`.
- `Rules` et `Strategy` : copier, rattacher, rattacher ou copier, laisser, par type, par élément et par défaut ; garder
  ce que le site cible a déjà reçu.
- `Planner`, l'aperçu : une étape par élément, `Create`, `Update`, `Keep`, `Link`, `Skip`, `Missing` ou `Unresolved`
  (`Action`), et les liens qui pointeront encore vers le site source.
- `Importer`, l'import en deux passes : les éléments pointés créés d'abord, chacun inscrit aussitôt dans la table des
  correspondances, puis les mises à jour et la deuxième écriture des éléments dont les liens ou les références ont
  changé ; `TransferReport`.
- `LinkRewriter` : les adresses du site source réécrites dans chaque chaîne des champs, ou signalées
  (`RemainingLink`).
- `Contract\SourceSiteInterface`, `Contract\TargetSiteInterface` (avec `Incoming`) et
  `Contract\IdentityMapInterface`, et `InMemoryIdentityMap`.
- `Identifier`, les vérifications des types, identifiants, sites et noms de champs ; les exceptions `InvalidTransfer`
  et `InvalidPackage`, sous `Exception\ContentTransferExceptionInterface`.
- Les cibles de fuzz `content-transfer-package` et `content-transfer-links`, et le banc d'essai
  `ContentTransferBench`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
