<!-- phil-dev source-sha256=1e10773d6e24cca2152e777fa796b13678ebe48bf6c0f30462f9bb1060bcb703 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/measurement` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `UnitRegistry`, les familles et les unités lues de données : longueur, masse, volume, aire, température et écart de
  température, durée, vitesse, consommation de carburant, énergie, pression et puissance, avec les codes UCUM et des
  facteurs exacts ; `withDefinitions()` ajoute des familles et des unités tirées d'une configuration, vérifiées et
  bornées.
- `Measurement`, une valeur exacte dans une unité, jamais un nombre à virgule flottante : des conversions qui gardent
  chaque chiffre d'une chaîne, l'arithmétique au sein d'une famille, des températures qui prennent des écarts, des unités
  réciproques comme les milles au gallon, l'arrondi dans chaque `RoundingMode`, la répartition sur plusieurs unités, et
  une forme texte qui se relit.
- `ChannelConversions`, l'unité dans laquelle chaque canal de vente montre une famille.
- `UnitPreferences`, l'unité dans laquelle une région écrit une quantité pour un usage, d'après les préférences d'unités
  de CLDR.
- `UnitFormatter`, une mesure écrite dans une locale en trois largeurs d'après les motifs d'unités de CLDR, avec les
  symboles numériques, les règles de pluriel et les motifs de liste d'ICU.
- Les données CLDR 49 sous `data/cldr/`, sous la Unicode License v3, et `bin/import-cldr.php` pour importer une autre
  version.
- Les exceptions, toutes sous `MeasurementException`.
- Des cibles de fuzz pour la lecture d'une mesure et des définitions d'unités, et des bancs d'essai des conversions.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
