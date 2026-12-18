<!-- phil-dev source-sha256=cde807fde3fe1cd0488430db3d43ee87b2372bfc91d2e14adbd7960c4006eb5b -->
# Confidentialité

Trois outils publient ou cherchent des positions sans en livrer une exacte. Tous sont en PHP simple et ne gardent aucun
état.

## Floutage par cellule

`Privacy\CellGrid` pose une grille fixe sur la Terre, des cellules d'environ autant de mètres de haut et de large que
son côté (de 10 m à 1 000 km). `blur()` donne le milieu de la cellule où tombe une position : toutes les positions
d'une cellule donnent le même milieu.

```php
use Phil\Geo\Distance;
use Phil\Geo\Privacy\CellGrid;

$grid = CellGrid::of(Distance::kilometers(1));
$shown = $grid->blur($member->position);   // the same for every member of that square kilometer
$cell = $grid->cellOf($member->position);  // Cell: row, column, key() "5065:-5740"
[$southWest, $northEast] = $grid->bounds($cell);
```

La grille est fixe exprès. Un bruit aléatoire ajouté à chaque réponse se moyenne sur des demandes répétées et rend la
position ; une cellule fixe donne chaque fois la même réponse. `Coordinates::blurred()`, qui arrondit les décimales,
fait aussi des cellules, mais leur largeur en mètres rétrécit vers les pôles ; une cellule de `CellGrid` garde sa
taille jusque vers 89,4°.

Une cellule seule ne cache pas une personne qui y est seule : comptez les positions par cellule et ne montrez une
cellule qu'au-delà d'un minimum, comme le fait la couche de voisinage de phil/map-bundle.

## Zones de confidentialité

`Privacy\PrivacyZone` est un cercle de 100 m à 50 km autour d'un lieu à cacher, un domicile le plus souvent. `hides()`
dit si une position est dedans, bord compris ; une application ne sert aucune position qui l'est.

```php
use Phil\Geo\Privacy\PrivacyZone;
use Phil\Geo\Privacy\PrivacyZones;

$zone = PrivacyZone::around($home, Distance::meters(400), $secret);
// Store $zone->center and $zone->radius, not $home.
$zones = PrivacyZones::of($zone, ...$others);
$served = iterator_to_array($zones->visible($track), false);
```

Un cercle centré sur le domicile le livre : les positions d'une course s'arrêtent sur le cercle, dont le milieu se
trouve facilement. `around()` déplace le milieu d'au plus la moitié du rayon, selon un cap et une longueur tirés d'un
HMAC-SHA-256 du lieu, sous une clé dérivée du secret par HKDF avec l'étiquette `phil_geo.privacy_zone`. Le même lieu et
le même secret donnent toujours la même zone, qui peut donc être recalculée ; le lieu reste à au moins un demi-rayon à
l'intérieur. Le secret est celui de l'application, d'au moins 16 octets, jamais montré ; `#[SensitiveParameter]` le
garde hors des traces de pile.

`PrivacyZone::of()` refait une zone gardée à partir de son milieu et de son rayon. `PrivacyZones` tient jusqu'à
1 000 zones ; `none()` n'en tient aucune.

## Filtre par rayon

`Radius::around($center, $distance)` garde les lieux à une distance d'un point au plus, les plus proches d'abord, ceux à
égale distance dans leur ordre. La distance vaut au plus la moitié de la circonférence de la Terre,
`Radius::MAX_METERS`.

```php
use Phil\Geo\Radius;

$radius = Radius::around($venue, Distance::kilometers(25));
$box = $radius->box;   // BoundingBox: narrow a database query on indexed columns first
$near = $radius->filter($candidates, static fn (Store $store): Coordinates => $store->position);
$radius->contains($point);   // on the circle included
```

Le rectangle englobant écarte la plupart des lieux avant tout calcul de distance. Quand le centre est la position du
visiteur, préférez trier et filtrer dans le navigateur, avec le contrôleur `distance-sort` de phil/geo-bundle et sa
valeur `radius` : la position n'atteint alors jamais le serveur.

## Déplacer un point

`Coordinates::moved($bearing, $distance)` donne le point atteint en parcourant une distance selon un cap, en degrés dans
le sens horaire depuis le nord, sur un grand cercle. Il franchit l'antiméridien et les pôles.
