<!-- phil-dev source-sha256=26256a043cadc280625dead2fa9a4980bce3ecb2179c66840b855590ae31b4cd -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/tax` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.2-alpha - 2026-12-16

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

## 0.1.1-alpha - 2026-12-11

### Ajouté

- `TaxExemption` : une exemption vérifiée sur pièce — les numéros d'inscription d'un revendeur, un certificat —, les
  codes qu'elle lève, pour le seul numéro vérifié (`isFor()`, espaces et casse à part), d'une date jusqu'à une autre
  exclue (`holdsOn()`) ; `remaining()` retire les taux exemptés d'une vente faite pendant qu'elle vaut.
  `InvalidExemption` refuse un numéro qu'aucune pièce ne porte, aucun code, ou une période qui finit quand elle
  commence.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `TaxRate` : un code et une part en parties par million ; `of()`, `ofPercent()`, `percent()`, `equals()`, et `taxOn()`,
  qui arrondit la moitié en s'éloignant de zéro en arithmétique entière.
- `TaxLine`, calculée ou déclarée, et `reversed()`.
- `TaxBreakdown` : des lignes sur une même base, chaque code de taux une seule fois ; `line()`, `totalTax()`,
  `totalWithTax()`, `reversed()`.
- `MultiRateTaxCalculator` : chaque taux sur la même base, une ligne chacun ; `extract()`, les taxes incluses dans un
  prix, et la base qu'elles laissent.
- `TaxException`, implémentée par `InvalidTaxRate`, `InvalidBreakdown` et `UntaxableBase`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
