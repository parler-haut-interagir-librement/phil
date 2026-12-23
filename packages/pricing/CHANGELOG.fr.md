<!-- phil-dev source-sha256=063a5d0dcc7fcba521b5d724b2f451919bf9085d21e9fca1b3c7dcd424aa2d98 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/pricing` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.1-alpha - 2026-12-22

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `Rate` : des parties par million ; `of()`, `zero()`, `ofBasisPoints()`, `ofPercent()` avec jusqu'à quatre décimales
  et un signe, `percent()`, `isNegative()`, `equals()`, `compare()`.
- `MarginCalculator` : `margin()`, `marginRate()` et `markupRate()` d'un prix et d'un coût, arrondis à la moitié en
  s'éloignant de zéro ou par tout `\RoundingMode` ; `markupFromMargin()` et `marginFromMarkup()` ; `summarize()` d'une
  ou de plusieurs lignes.
- `PricedLine` (prix unitaire, coût unitaire, quantité ; revenu, coût total, marge), qui refuse un prix et un coût de
  signes opposés, et `MarginSummary`, dont les taux sont calculés sur les totaux.
- `PriceCalculator` : `priceForMargin()`, `priceForMarkup()` et `priceForCostShare()`, arrondis en s'éloignant de zéro
  pour que la cible soit toujours atteinte.
- `DiscountCascade` : des taux de remise successifs dans l'ordre donné, chaque étape arrondie séparément ;
  `DiscountedPrice` avec ses `DiscountStep`, `totalDiscount()` et `effectiveRate()`.
- `PriceEndingRule`, `PriceEnding` (un pas et une terminaison comme ,99, ,95 ou une unité entière ; vers le haut, au
  plus proche ou vers le bas par `\RoundingMode` ; jamais sous zéro ni sous un plancher) et `PriceEndingBands` (une
  règle par tranche de prix).
- `SuggestedRetailPrice`, toujours supérieur à zéro, avec sa `SuggestedRetailPriceSource` : `fromSupplier()`,
  `fromCost()` par une majoration arrondie en s'éloignant de zéro ou par tout `\RoundingMode`, `keystone()` (une
  majoration de 100 %, `isKeystone()`) et `fromWholesale()` ; `ended()` par toute `PriceEndingRule`, qui garde le prix
  sans terminaison et ne descend jamais sous le coût ou le prix de gros d'où il vient ; `compare()` à un prix de vente.
- `RetailPriceComparison` : `difference()`, le `rate()` signé et le `rateBelow()` positif d'un prix de vente par
  rapport à un prix suggéré, `isBelow()`, `isAbove()` et `isAtSuggestedPrice()`, qui refuse une autre devise et un prix
  de vente négatif.
- `WholesalePriceList` : un prix de gros tiré d'un coût et d'une majoration, avec des paliers de quantité par
  majoration (`fromMarkup()`) ou par prix unitaire (`from()`), ajoutés en ordre croissant et n'augmentant jamais le prix
  unitaire ; `basePrice()`, `unitPriceFor()`, `totalFor()` et `tierFor()`, chaque `WholesaleTier` avec sa quantité, son
  prix unitaire et sa majoration.
- `PricingException`, implémentée par `InvalidRate`, `InvalidPricing`, `UndefinedRate` et `AmountOutOfRange`.
- Des tests unitaires et de propriétés, un test de chaque exemple de la documentation des prix suggérés et des prix de
  gros, et des bancs d'essai phpbench des sommaires, des cascades et des prix terminés.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
