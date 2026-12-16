<!-- phil-dev source-sha256=d48b977b31fc0970cd4b63a13336acc6e14d9ca3c311427a93fede3b18410f3c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/benefit-deliverables` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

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
