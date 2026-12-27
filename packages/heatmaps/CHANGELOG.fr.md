<!-- phil-dev source-sha256=88ba093dc60fee66db7812cb7a527f04823663a4239043e0d28e18a0e746df91 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/heatmaps` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

### Modifié

- La documentation ne dit plus qu'un visiteur ne peut pas atteindre le seuil seul : il compte des affichages, et un
  visiteur qui recharge la page compte de nouveau. Choisissez un seuil plus haut là où quelques visiteurs reviennent
  souvent.

## 0.1.2-alpha - 2026-12-26

### Sécurité

- Refuse `phil/analytics-bundle` avant la 0.4.1-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/routing` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.0-alpha - 2026-12-15

### Ajouté

- `ContributionJson` et `Contribution` : la balise d'un affichage, son chemin, ses clics en fractions de la page et
  sa profondeur de défilement ; tout autre champ refusé, dans 16 Kio, 100 clics et un chemin de 2048 octets.
- `HeatmapPlan` : les routes déclarées, en `RouteCollection` de `symfony/routing`, le seuil de petit nombre, le niveau
  le plus fin de la grille, la période et les zones exclues de chaque route.
- `SmallNumberThreshold` et `DeviceClass` : au moins 2 affichages par compte montré ; ordinateur, tablette ou mobile.
- `ContributionRecorder` et `RecordOutcome` : rien de compté sous Do Not Track ou Global Privacy Control, ni sous un
  chemin qui ne reconnaît aucune route déclarée ; un clic dans une zone exclue écarté ; un compte par cellule et par
  affichage à chaque niveau.
- `Point`, `ExcludedArea` et `ScrollBand` : fractions de la page, zones où aucun clic ne compte, profondeurs par
  bandes de 5 %.
- `Grid\GridCell` : la grille hiérarchique, de la page entière jusqu'à 256 × 256 cellules.
- `Period\HeatmapPeriod` et `Period\PeriodGranularity` : semaines ISO ou mois, en UTC, fixés à l'ingestion.
- `Store\HeatmapKey`, `Store\HeatmapStore` et `Store\InMemoryHeatmapStore` : comptes par site, route, classe
  d'appareil et période, et leur rétention par période.
- `Reading\HeatmapReader`, avec `ClickHeatmap`, `ShownCell`, `ScrollHeatmap` et `ScrollStep` : cartes lues sous le
  seuil de petit nombre, cellules fondues dans une plus grande et bandes de défilement regroupées jusqu'à l'atteindre,
  une carte sous le seuil retenue.
- `Rendering\SvgHeatmapRenderer` : un SVG à poser sur une capture de la page, en `currentColor`.
- La cible de fuzz `heatmaps-contribution-json`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, dont `doc/usage.md`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
