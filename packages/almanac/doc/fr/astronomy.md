<!-- phil-dev source-sha256=4403f44d57f3b98cfbf8327d1a876680d869af002301e70edfb125f8bf2c4607 -->
# Astronomie et calendriers

Le ciel est calculé, jamais lu dans une table, avec les algorithmes de Jean Meeus, *Astronomical Algorithms*,
2e édition (Willmann-Bell, 1998). Chaque instant est en UTC.

| Type | Méthode | Plage | Précision |
|---|---|---|---|
| `Seasons::of(year, Season)` | Chapitre 27 : l'instant moyen du tableau 27.B, les 24 termes périodiques du tableau 27.C | 1000–3000 | À une minute près sur le XXIe siècle |
| `MoonPhases::between(from, until, phases)`, `jde(k, phase)` | Chapitre 49 : la phase moyenne, ses termes périodiques et les 14 arguments planétaires | 1000–3000 | Quelques secondes |
| `Sun::longitude(jde)`, `declination(jde)`, `rightAscension(jde)` | Chapitre 25, faible précision | toutes | 0,01° |
| `Sun::equationOfTime(jde)` | Chapitre 28, formule 28.3 de Smart | toutes | Quelques secondes |
| `SunTimes::on(place, day)` | Le passage au méridien et l'angle horaire de chaque hauteur, relus quatre fois | 1000–3000 | Une minute entre les cercles polaires |
| `Sun::distance(jde)`, `obliquity(jde)`, `nutation(jde)` | Chapitres 25 et 22 | toutes | 0,0001 ua; quelques secondes d'arc |
| `Moon::position(jde)` | Chapitre 47, tous les termes des tables 47.A et 47.B | toutes | 10″ en longitude, 4″ en latitude |
| `Eclipses::solar(from, until)`, `lunar(from, until)`, `solarAt(k)`, `lunarAt(k)` | Chapitre 54 | 1000–3000 | Deux minutes; γ à 0,005 près |
| `EclipseViews::of(eclipse, ...places)` | Le Soleil et la Lune dans le ciel d'un lieu : chapitres 11, 12, 13, 25 et 47 | 1000–3000 | Une minute; magnitude à 0,01 près |

Les algorithmes donnent le Temps terrestre. `JulianDay` retire ΔT avec les polynômes d'Espenak et Meeus de 1900 à
2150 (75 s pour le milieu de 2026, alors qu'on observe 69 s), et avec leur parabole à long terme en dehors : environ
35 minutes en 1000 et 74 en 3000. ΔT n'est pas connu si loin d'aujourd'hui : un instant à ces époques peut être décalé
de quelques minutes, ce qui reste bien moins qu'un jour.

## Lever, coucher et crépuscules

Un `Place` est une latitude, positive au nord, une longitude, positive à l'est, en degrés décimaux, et le fuseau horaire
dans lequel ses heures se lisent; une coordonnée hors de sa plage est une `InvalidPlace`. `SunTimes::on($place, $day)`
donne le `SolarDay` de la date où tombe `$day` dans ce fuseau horaire :

| Membre | Donne |
|---|---|
| `noon` | Le midi solaire, le passage du Soleil au méridien |
| `sunrise()`, `sunset()` | Le moment où le bord supérieur du Soleil franchit un horizon marin; null sous le Soleil de minuit ou dans la nuit polaire |
| `dawn(Twilight)`, `dusk(Twilight)` | Le début et la fin d'un crépuscule : civil par défaut, nautique, astronomique, soit le centre du Soleil à 6°, 12° ou 18° sous l'horizon |
| `sun`, `twilight(Twilight)` | Le `Crossing` de chaque hauteur : `morning`, `evening`, et `Altitude` (`Crosses`, `AlwaysAbove`, `AlwaysBelow`) |
| `dayLength()` | Les secondes du lever au coucher : 86 400 sous le Soleil de minuit, 0 dans la nuit polaire |

Le passage au méridien est le midi moyen à la longitude du lieu, corrigé par l'équation du temps. Chaque franchissement
part de lui : l'angle horaire où le centre du Soleil atteint la hauteur, pour la déclinaison du Soleil à cet instant,
donne un premier instant, où la déclinaison et l'équation du temps sont relues, quatre fois. Le lever et le coucher
placent le centre du Soleil à 0,8333° sous l'horizon (34′ de réfraction et 16′ de demi-diamètre du Soleil), comme les
tables publiées; l'altitude du lieu et le terrain autour ne sont pas comptés.

Un franchissement appartient au jour solaire qui entoure le midi de la date : à Reykjavík en juin, le coucher après
minuit est celui du soir, à la date suivante. Les heures sont à une minute près de celles qui sont publiées entre les
cercles polaires; près des jours où le Soleil ne fait qu'effleurer une hauteur, à quelques minutes près.

```php
use Phil\Almanac\Astronomy\SunTimes;
use Phil\Almanac\Astronomy\Twilight;
use Phil\Almanac\Place;

$zone = new DateTimeZone('America/Toronto');
$day = SunTimes::on(new Place(45.5017, -73.5673, $zone), new DateTimeImmutable('2026-06-20', $zone));

$day->sunrise()?->format('H:i');               // 05:05
$day->sunset()?->format('H:i');                // 20:46
$day->dawn(Twilight::Nautical)?->format('H:i'); // 03:36
```

## Éclipses

`Eclipses::solar($from, $until)` et `Eclipses::lunar($from, $until)` donnent, dans l'ordre, les éclipses dont le maximum
tombe dans une période, fin exclue. Chaque nouvelle ou pleine lune proche d'un nœud de l'orbite de la Lune est corrigée
à l'instant du maximum de l'éclipse; son `gamma`, la plus courte distance de l'axe de l'ombre au centre de la Terre en
rayons terrestres, et le rayon `u` de l'ombre indiquent s'il y a une éclipse et de quel genre.

| Type | Membres |
|---|---|
| `SolarEclipse` | `at`; `kind`, un `SolarEclipseKind` (`Total`, `Annular`, `Hybrid`, `Partial`); `central`; `gamma`; `magnitude`, pour une éclipse partielle seulement |
| `LunarEclipse` | `at`; `kind`, un `LunarEclipseKind` (`Total`, `Partial`, `Penumbral`); `gamma`; `penumbralMagnitude`, `umbralMagnitude`; les durées `penumbral`, `partial` et `total`, chacune un début et une fin, null pour une phase que l'éclipse n'a pas |

Comparé à toutes les éclipses des [catalogues de la NASA](https://eclipse.gsfc.nasa.gov/eclipse.html) de 1001 à 2999,
environ 4 800 pour chaque astre, le maximum est à deux minutes près et les magnitudes de celles de la Lune à 0,01 près.
Seule une éclipse à la toute limite d'en être une peut différer. Pour chaque astre, il en manque une sur ces vingt
siècles : celle du Soleil du 5 janvier 1935, de magnitude 0,0013, et celle de la Lune du 11 février 2791, de magnitude
0,0006. Trois éclipses de Lune sont données que le catalogue n'a pas, en 1579, 1600 et 1864, de magnitude inférieure à
0,004. De 2001 à 2100, les 224 éclipses de Soleil et les 228 éclipses de Lune y sont toutes. De même, le genre diffère
pour quelques éclipses à la limite de deux genres : celle du 4 avril 2015 est partielle ici, et totale là-bas pour
0,0008 du diamètre de la Lune.

La série du chapitre 54 donne un seul `gamma` pour les deux astres. C'est celui d'une éclipse de Soleil : pour une
éclipse de Lune, dont l'ombre se rencontre à la Lune et non sur la Terre, `gamma` est pris 1/389 plus petit, le rapport
des distances de la Lune et du Soleil. Il est alors à 0,005 près de celui du catalogue, au lieu de 0,008. Sans cela, onze
éclipses de Lune de plus, par le bord de la pénombre, manquent, dont celle du 18 juillet 2027.

### D'où une éclipse se voit

`EclipseViews::of($eclipse, ...$places)` dit ce qu'un `Place` voit d'une éclipse, un `EclipseView`, ou null quand elle
n'y est pas visible. De plusieurs lieux, une région, elle donne la vue de celui qui la voit le mieux : null quand aucun
ne la voit.

| Membre | Donne |
|---|---|
| `kind` | Ce que le lieu voit : `Total`, `Annular` ou `Partial` pour le Soleil, `Total`, `Partial` ou `Penumbral` pour la Lune. Une éclipse totale de Soleil est `Partial` de la plupart des lieux qui la voient; `Hybrid` n'est jamais le genre d'un lieu |
| `at` | Le maximum de l'éclipse pour le lieu, dans son fuseau horaire; quand le Soleil ou la Lune est alors couché, le moment le plus proche où il est levé, à son lever ou à son coucher |
| `magnitude` | Pour le Soleil, la fraction de son diamètre couverte à `at`; le diamètre de la Lune sur celui du Soleil quand elle est totale ou annulaire. Null pour la Lune |
| `place` | Le lieu |

```php
use Phil\Almanac\Astronomy\Eclipses;
use Phil\Almanac\Astronomy\EclipseViews;
use Phil\Almanac\Place;

$zone = new DateTimeZone('America/Toronto');
$montreal = new Place(45.5017, -73.5673, $zone);
[$eclipse] = Eclipses::solar(new DateTimeImmutable('2026-08-01', $zone), new DateTimeImmutable('2026-09-01', $zone));

$eclipse->kind;                                // SolarEclipseKind::Total, in Spain and Iceland
$view = EclipseViews::of($eclipse, $montreal);
$view?->kind;                                  // SolarEclipseKind::Partial
$view?->magnitude;                             // 0.29
```

Le Soleil et la Lune sont placés dans le ciel du lieu, vus de là et non du centre de la Terre, et levés quand leur bord
supérieur dépasse un horizon marin, comme pour le lever du Soleil. Comparé aux vues calculées avec les éléments de Bessel
de la NASA pour onze éclipses de Soleil et 21 lieux des deux hémisphères, le genre est le même chaque fois, le maximum à
une minute près, et la magnitude à 0,006 près, 0,008 au lever ou au coucher. Comparé aux éléments de son Lunar Eclipse
Explorer pour les 228 éclipses de Lune de 2001 à 2100 et huit lieux, la phase vue est la même, sauf dans huit cas sur
1 824, où la Lune se lève ou se couche quand la phase change, ou bien où l'éclipse elle-même est à la limite de son
genre.

- **Près du bord de la trajectoire d'une éclipse totale ou annulaire**, à quelques kilomètres près de chaque côté, le
  genre n'est pas certain.
- **Loin d'aujourd'hui**, ΔT n'est pas connu : vers l'an 1000 ou 3000, un lieu peut voir ce que voit un autre à quelques
  degrés à l'ouest ou à l'est.
- **Le terrain, l'altitude du lieu et la météo ne sont pas comptés** : une éclipse à l'horizon peut être cachée.
- **Une éclipse de Lune par la pénombre** compte comme vue, même si l'œil remarque à peine la plupart d'entre elles :
  `penumbralMagnitude` indique les plus profondes.

Une règle garde celles qui sont visibles : `solar eclipse visible from 45.5017 -73.5673` ([rules.md](rules.md)).

## Pâques

`Easter::western()` suit le comput grégorien (l'algorithme anonyme du chapitre 8 de Meeus). `Easter::orthodox()` suit
le comput julien, écrit dans le calendrier grégorien : 13 jours plus tard de 1900 à 2099. Les deux couvrent 1583 à
4099 et donnent minuit dans le fuseau horaire demandé.

## Le Nouvel An chinois

`ChineseNewYear::of()` suit les règles du calendrier de la Chine depuis 1645. Les jours sont à l'heure de la Chine; le
onzième mois contient le solstice de décembre; dans une année de treize mois, d'un onzième mois au suivant, le premier
mois sans terme principal (l'entrée du Soleil dans un signe) devient un mois intercalaire. Le nouvel an tombe deux
nouvelles lunes après le début du onzième mois, trois quand un onzième ou un douzième mois intercalaire s'intercale,
comme à la fin de 2033. `animal()` et `element()` suivent les cycles de douze et de dix : 2026 est l'année du cheval
de feu. Une année lit le solstice de décembre qui la précède et les nouvelles lunes après le suivant : `of()` donne les
années de 1001 à 2999, de `ChineseNewYear::FIRST_YEAR` à `LAST_YEAR`.

Les erreurs de plage sont des `OutOfRange`.
