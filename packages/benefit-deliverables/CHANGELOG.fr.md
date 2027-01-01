<!-- phil-dev source-sha256=9d65dbac0438daeeee12dda2bf97b14db1d24b7d2336a0fdcb0028bb5fa32174 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/benefit-deliverables` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Ajouté

- `ShippingExports::withdraw()` efface tout de suite le fichier d'un export, avant son expiration, quand une de ses
  adresses a été corrigée depuis : son lien ne remet plus rien, son enregistrement reste au journal, et les autres
  exports gardent leur fichier. Voir [Retirer un fichier](doc/fr/shipping-exports.md#retirer-un-fichier).

## 0.3.0-alpha - 2026-12-29

### Ajouté

- `ExportRecord::$incompleteAddresses` : les lignes dont l'adresse n'a pas un
  champ que son pays demande, ou pas de nom, ou a un code postal qui n'est pas de son pays. Les lignes restent dans le
  fichier. Un journal qui ne garde pas le nombre relit zéro : ajoutez une colonne, zéro par défaut.

### Corrigé

- Un avantage dont le code est un nombre, comme `7`, figure dans la liste lue pour lui seul et dans son export
  d'expédition : il manquait aux deux sans rien dire, et la liste de tous les avantages échouait avec une `TypeError`.
- `Checklist::markDone()` marque un membre dont l'identifiant est un nombre, comme `42` : il était laissé de côté comme
  si rien ne lui était dû, et restait parmi ceux qu'il faut encore servir.

## 0.2.2-alpha - 2026-12-26

### Sécurité

- Exige `phil/spreadsheet` 0.3.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.1-alpha - 2026-12-22

### Corrigé

- Un export d'expédition expire après le temps prévu autour d'un changement d'heure, quand l'horloge est dans un fuseau
  qui en a un : l'écart était d'une heure.

## 0.2.0-alpha - 2026-12-18

`ExportFileStore` a une nouvelle méthode, `ExportJournal::record()` reçoit chaque export deux fois, et
`ExportRecord` a un statut.

### Modifié

- `ExportJournal::record()` est appelée deux fois pour un export : d'abord une réservation, sans ligne comptée, avant
  l'écriture de son fichier, puis l'export une fois écrit, qui la remplace. Une implémentation qui insère doit
  remplacer un enregistrement du même identifiant.
- Un export refusé pendant l'écriture de son fichier, un avantage qui n'expédie rien ou trop de lignes, laisse sa
  réservation dans le journal comme trace de la tentative, consignée de nouveau par `ExportJournal::record()` au statut
  `ExportStatus::Refused`, son fichier noté effacé aussitôt ; `ExportJournal::fileErased()` n'est plus appelée pour
  lui.
- `LocalExportFileStore` nomme ses fichiers temporaires d'après leur export, `<id>.` et des lettres et chiffres au
  hasard.

### Ajouté

- `Export\ExportStatus` et `ExportRecord::$status` : un export est `Reserved` jusqu'à l'écriture de son fichier, puis
  `Written`, ou `Refused` s'il s'est arrêté pendant l'écriture de son fichier. Le dernier argument d'`ExportRecord` vaut
  `Written` par défaut, pour que les enregistrements des versions antérieures se relisent comme écrits ; un journal
  stocke `$status->value`. Seul un export écrit compte des lignes ou peut être téléchargé ; un export refusé a son
  fichier effacé. `ExportRecord::refused()`.
- `ShippingExports` prend `$eraseFilesOlderThanSeconds`, un jour par défaut, de la vie d'un export à 30 jours : l'âge
  à partir duquel `purge()` efface un fichier, quoi qu'en dise le journal. Augmentez-le quand les serveurs qui partagent
  le répertoire ne s'accordent pas sur l'heure.
- `ExportFileStore::eraseWrittenBefore()` : efface les fichiers écrits pour la dernière fois avant un moment, avec ce
  qu'une écriture interrompue a laissé, et donne les exports dont il a effacé le fichier. `LocalExportFileStore`
  l'implémente.

### Sécurité

- Un export de livraison ne survit plus à son échéance quand le processus s'arrête entre l'écriture de son fichier et
  son enregistrement : l'enregistrement est réservé avant l'écriture du fichier, et expire avec lui. `purge()` efface
  aussi tout fichier plus vieux que la plus longue vie d'un export, un jour par défaut, que le journal le nomme ou non,
  et les fichiers temporaires laissés par une écriture coupée, ceux des versions antérieures, `export-…`, compris.
  Avant, un tel fichier restait dans le répertoire avec les adresses qu'il contenait, jamais purgé.
- Exige `phil/spreadsheet` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-12-16

### Modifié

- Exige `phil/spreadsheet` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `phil/spreadsheet` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-12-08

### Sécurité

- Exige `phil/address` 0.1.1-alpha, dont `DataImporter` n'efface plus les fichiers vers lesquels pointe un lien
  symbolique ; les versions antérieures ne sont plus acceptées.

### Modifié

- `Export\ShippingExports::export()` identifie un export par un UUID v7 de `symfony/uid`, désormais requis, sous la
  forme RFC 9562 en minuscules (36 caractères, ordonnés par moment de création) au lieu de 32 chiffres hexadécimaux
  aléatoires ; un `ExportJournal` et un `ExportFileStore` gardent 36 caractères. `ExportRecord::isId()` et les liens de
  téléchargement acceptent toujours les 32 chiffres d'un export fait avant, `ExportRecord::ID` donnant le motif des
  deux.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `Period`, `Benefit` et `Entitlement` : ce qui est dû à chaque membre pour une période, le palier laissé à la source ;
  un membre nommé par un identifiant stable, jamais par une adresse courriel.
- Le port `Contract\EntitlementSource`, par pages ordonnées par membre et pour des membres nommés, pour que le paquet ne
  dépende d'aucun module d'abonnements.
- `Checklist` : les lignes d'une période, `ChecklistItem` et `ChecklistPage`, chaque ligne ou celles de `remaining()`,
  un avantage ou tous, par pages de 1 à 1000 membres ; `markDone()` un par un ou par lot d'au plus 1000, les membres à
  qui l'avantage n'est pas dû écartés, la première `Delivery` gardée ; `unmark()` ; `DeliverableKey` et le port
  `Contract\DeliverableStore`.
- `Export\ShippingExports` : le fichier CSV des livrables encore à servir d'un avantage qui s'expédie, écrit par
  `phil/spreadsheet` avec les formules neutralisées, qui ne contient que le nom, les lignes de l'adresse, la ville, la
  région, le code postal, le pays et le code de l'avantage, jamais l'adresse courriel, l'identifiant ou le palier d'un
  membre ; les membres sans adresse écartés et comptés ; 50 000 lignes au plus par défaut ; `download()` par un lien
  signé ; `purge()` des fichiers échus.
- `Export\ExportRecord`, `Export\ExportResult` et le port `Contract\ExportJournal` : chaque export inscrit, qui l'a
  demandé, quand, combien de lignes, jusqu'à quand son fichier est gardé, quand il a été effacé.
- `Export\DownloadLinks` : des jetons signés par HMAC-SHA256 sur l'export et son échéance, sous une clé dérivée du
  secret avec HKDF, lus strictement, comparés en temps constant ; le même refus quelle que soit la raison.
- Le port `Contract\ExportFileStore`, et `Export\LocalExportFileStore` : des fichiers `0600` dans un répertoire, écrits
  en entier ou pas du tout.
- Le port `Contract\DeliveryAddressProvider`, qui lit une adresse `phil/address` par membre.
- Le port `Contract\DeliverableShipper`, avec `Shipping\ShipmentRequest` et `Shipping\ShipmentReceipt`, pour l'API d'un
  transporteur ; aucun adaptateur.
- `Exception\InvalidDeliverable` et `Exception\ExportRefused`.
- La cible de fuzz `benefit-deliverables-token`, avec ses germes.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
