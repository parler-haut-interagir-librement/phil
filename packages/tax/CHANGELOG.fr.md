<!-- phil-dev source-sha256=7581fce2ea01c61d559cffdab52c92987fdd7bb6591deff88149ea05a1420836 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/tax` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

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
