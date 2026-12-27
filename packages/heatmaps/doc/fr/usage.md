<!-- phil-dev source-sha256=e00e72e429d0590bb46eebf47a75af191d9b5eeeddbaf017da639aa2a5547560 -->
# Utilisation

## La balise

Quand un affichage se termine — à `pagehide`, par `navigator.sendBeacon()` — la page envoie un seul objet JSON :

```json
{"path": "/shop/tea", "clicks": [[0.5, 0.25], [0.12, 0.9]], "scroll": 0.8}
```

- `path` est le chemin de la page ; la chaîne de requête et le fragment sont écartés quand il est comparé.
- `clicks` liste où la page a reçu des clics, chaque `[x, y]` en fractions de la largeur de la mise en page et de la
  hauteur du document, de 0 à 1. Il est facultatif.
- `scroll` est le point le plus bas lu, en fraction de la hauteur du document. Il est facultatif.

`ContributionJson` refuse tout autre champ, un document de plus de 16 Kio ou de plus de 100 clics, un chemin de plus
de 2048 octets et toute valeur hors de la page, par `InvalidContribution` : rien d'une balise refusée n'est compté. La
classe d'appareil ne vient pas de la balise mais du `User-Agent`, lu sur le serveur, par exemple par
`phil/analytics-bundle`.

## Le plan

```php
use Phil\Heatmaps\{ExcludedArea, HeatmapPlan, Point, SmallNumberThreshold};
use Phil\Heatmaps\Period\PeriodGranularity;
use Symfony\Component\Routing\{Route, RouteCollection};

$routes = new RouteCollection();
$routes->add('home', new Route('/'));
$routes->add('product', new Route('/shop/{slug}'));

$plan = new HeatmapPlan(
    $routes,
    SmallNumberThreshold::of(10),
    finestLevel: 5,
    granularity: PeriodGranularity::Month,
    excludedAreas: ['product' => [ExcludedArea::between(Point::of(0, 0.8), Point::of(1, 1))]],
);
```

- **Seule une route déclarée est cartographiée**, sous son nom, reconnue comme un GET par le `UrlMatcher` de
  `symfony/routing`. Un chemin qui n'en reconnaît aucune ne compte rien : un chemin forgé ne crée aucune carte, et un
  paramètre comme un nom d'usager n'est jamais gardé. La chaîne de requête et le fragment sont écartés avant.
- Le seuil vaut au moins 2 : un compte d'un seul affichage désignerait son visiteur.
- Le niveau le plus fin, de 1 à 8, borne la grille : le niveau 5 a 32 × 32 cellules.
- La période est une semaine ISO ou un mois, en UTC. Un site garde une seule granularité : lire une semaine à côté des
  jours ou des semaines chevauchantes qui la composent livrerait, par différence, les petits comptes que chacune cache.
- Une zone exclue, bords compris, écarte tout clic qui y tombe : un formulaire, un menu de compte, toute zone dont les
  clics diraient ce qu'un visiteur a saisi ou qui il est.

## L'enregistreur

```php
use Phil\Heatmaps\ContributionRecorder;

$outcome = new ContributionRecorder($store, $clock)->record('shop', $plan, $contribution, $device, $optedOut);
```

`record()` rend un `RecordOutcome` :

| Issue | Quand |
|---|---|
| `OptedOut` | `$optedOut` est vrai : le navigateur envoie `DNT: 1` ou `Sec-GPC: 1` ; rien de la contribution n'est lu. |
| `UndeclaredRoute` | Le chemin ne reconnaît aucune route déclarée. |
| `NothingToRecord` | Chaque clic tombe dans une zone exclue, et aucune profondeur n'a été envoyée. |
| `Recorded` | La contribution a compté. |

Un affichage enregistré ajoute un à chaque cellule que ses clics ont atteinte, **une fois par cellule**, à chaque
niveau de la page entière jusqu'au plus fin, et un à la bande de sa profondeur de défilement. Plusieurs clics d'un
affichage sur une cellule comptent une fois.

Le seuil compte des affichages, pas des personnes. Un visiteur qui recharge la page compte de nouveau, et peut
l'atteindre seul : le paquet ne garde rien qui dirait que les deux visites viennent d'une même personne. Là où quelques
visiteurs reviennent souvent, sur un site interne ou une page derrière une connexion, choisissez un seuil plus haut.

## La grille

`GridCell` est un carré de la page. Le niveau 0 est la page entière, et chaque niveau partage chaque cellule du niveau
au-dessus en quatre : le niveau `n` a 2ⁿ colonnes et 2ⁿ rangées. Une cellule s'écrit `niveau/colonne/rangée`, comme
`3/5/2` ; `GridCell::containing()` donne la cellule d'un niveau où tombe un point.

## Le lecteur

```php
use Phil\Heatmaps\Reading\HeatmapReader;
use Phil\Heatmaps\Store\HeatmapKey;

$key = new HeatmapKey('shop', 'product', DeviceClass::Mobile, HeatmapPeriod::fromString('2026-12'));
$reader = new HeatmapReader($store);
$clicks = $reader->clicks($key, $plan);
$scroll = $reader->scroll($key, $plan);
```

Le seuil de petit nombre s'applique quand une carte est lue ; le magasin garde chaque compte entier.

- **Clics.** Une cellule est partagée en ses quatre enfants seulement quand chaque enfant qu'un affichage a atteint
  atteint le seuil ; sinon, elle est montrée entière. Les cellules montrées ne se chevauchent jamais, si bien
  qu'aucun parent moins ses enfants ne livre un petit compte. Une carte dont la page entière est sous le seuil est
  retenue : `isWithheld()` est vrai et elle n'a aucune cellule.
- **Défilement.** Les bandes sont regroupées du bas de la page vers le haut jusqu'à ce que chaque groupe atteigne le
  seuil. Chaque `ScrollStep` dit combien d'affichages ont lu au moins jusque-là ; le premier est à 0 % avec tous les
  affichages. Entre deux paliers, au moins le seuil d'affichages s'est arrêté.

## Le rendu

```php
use Phil\Heatmaps\Rendering\SvgHeatmapRenderer;

$svg = new SvgHeatmapRenderer()->render($clicks, 'Clicks on the product page, mobile, December 2026');
```

Le SVG s'étire à la boîte qu'on lui donne, pour se poser sur une capture de la page à la largeur de la classe
d'appareil. Chaque cellule montrée est un carré en `currentColor`, d'autant plus opaque que plus d'affichages l'ont
atteinte, avec son compte dans `data-page-views` et dans un `<title>`. Le titre de la carte est échappé.

## Rétention

`HeatmapStore::forgetBefore($site, $period)` oublie les comptes d'un site pour chaque période qui commence avant celle
donnée. Lancez-le selon un horaire, avec la rétention que le site déclare.
