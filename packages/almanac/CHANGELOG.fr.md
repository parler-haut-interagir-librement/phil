<!-- phil-dev source-sha256=a9e3d8a33b295693cb1ecc52e9ebfcd5e34f90d49f72134c5cf4f7bbbabb9ba2 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/almanac` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Ajouté

- `Astronomy\EclipseViews::of()` et `EclipseView` : ce qu'un lieu, ou le mieux placé de plusieurs, voit d'une éclipse de
  Soleil ou de Lune (totale, annulaire, partielle, par la pénombre, ou rien), le moment de son maximum là-bas, et la
  magnitude pour le Soleil.
- `EclipseRule::visibleFrom()` et son texte, `solar eclipse visible from 45.5017 -73.5673, 48.8566 2.3522` : seulement
  les éclipses qui se voient d'un des lieux au moins. `EclipseRule::eclipses()` donne les éclipses d'une période, pas
  seulement leurs instants.
- `Astronomy\Moon::position()`, la longitude, la latitude et la distance de la Lune par le chapitre 47 de Meeus;
  `Sun::distance()`, `Sun::obliquity()` et `Sun::nutation()`.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- L'éclipse de Lune du 18 juillet 2027, qui ne fait qu'effleurer la pénombre, manquait, comme dix autres du catalogue
  de la NASA de 1001 à 2999, dont celle du 6 juin 2096. La méthode donne la distance de la Lune à l'axe de l'ombre telle
  que l'a une éclipse de Soleil, 1/389 trop grande pour une éclipse de Lune : `gamma`, les magnitudes, les phases et, à
  la limite de deux genres, le genre d'une éclipse de Lune changent un peu avec elle.

## 0.2.0-alpha - 2026-12-08

### Ajouté

- La comparaison des levers et couchers du soleil avec `date_sun_info()` demande à PHP le jour dans le fuseau du lieu
  lui-même : lancée à Toronto, elle comparait le 1er janvier de Sydney au 31 décembre.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `Rule\Rule` et ses sortes — `FixedDate`, `NthWeekday`, `RelativeWeekday`, `EasterSunday`, `DayOfYear`,
  `WeekdayOnMonthDay`, `MoonPhaseRule`, `SeasonRule`, `ChineseNewYearRule`, `EclipseRule`, `Offset` —, lues de leur
  texte par `RuleParser` et récrites par `__toString()`.
- `Definition`, `DateSpan`, `ComputedDate` et `Almanac` : les dates d'une période, par début puis par titre.
  `Rule\WithinTheYear`, implémentée par chaque règle de la bibliothèque : `Almanac::between()` ne lit que les années à
  partir desquelles les dates d'une telle règle peuvent toucher la période, une année pour un mois d'une date fixe là où
  quatre sont lues sans elle.
- `Astronomy\Seasons` et `Season`, `Astronomy\MoonPhases`, `MoonPhase` et `Phase`, `Astronomy\Sun` : les équinoxes et
  les solstices, les phases de la Lune et la longitude du Soleil par les algorithmes de Meeus, de 1000 à 3000 ; le
  Nouvel An chinois de 1001 à 2999.
- `Place`, `Astronomy\SunTimes`, `SolarDay`, `Crossing`, `Altitude` et `Twilight` : le midi solaire, le lever, le
  coucher et les crépuscules civil, nautique et astronomique d'un lieu un jour donné, le soleil de minuit et la nuit
  polaire ; `Sun::declination()`, `rightAscension()` et `equationOfTime()` ; `InvalidPlace`.
- `Astronomy\Eclipses`, `SolarEclipse`, `SolarEclipseKind`, `LunarEclipse` et `LunarEclipseKind` : les éclipses solaires
  et lunaires selon le chapitre 54 de Meeus, leur sorte, γ et leurs magnitudes, et les phases d'une éclipse lunaire ;
  `Rule\EclipseRule`, lue de `solar eclipse`, `total lunar eclipse` et des autres sortes.
- `Easter` : le dimanche de Pâques occidental et orthodoxe, de 1583 à 4099.
- `ChineseNewYear` : le nouvel an selon les règles du calendrier chinois, mois intercalaires compris ; l'animal et
  l'élément de l'année. `ChineseNewYear::of()` calcule une année une fois et la garde pour le processus.
- `AlmanacException`, `InvalidRule`, `InvalidPlace` et `OutOfRange`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
