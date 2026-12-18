<!-- phil-dev source-sha256=ee9b92713b82c739804da5effe13174b7510d9630efcc5ecdc42ef45939762d6 -->
# Twig

| Nom | Genre | Donne |
|---|---|---|
| `geo_distance(from, to)` | fonction | La `Distance` entre deux `Coordinates` ; `null` quand l'une manque |
| `format_distance(locale = null, system = 'metric')` | filtre | `850 m`, `12,3 km` en `fr_CA` ; `7.7 mi` avec `imperial` ; vide pour `null` |
| `geo_attributes(position, decimals = 7)` | fonction, HTML sûr | Les attributs d'un lieu que trie le contrôleur `distance-sort` : sa cible et sa position, avec ce nombre de décimales |
| `geo_blur(meters)` | filtre | Le milieu de la cellule du `CellGrid` de phil/geo, de `meters` de côté, où tombe la position ; `null` pour `null` |
| `geo_visitor_country()` | fonction | Le code ISO 3166-1 alpha-2 du pays du visiteur, `CA` ; `null` sans localisateur d'IP ou pour une adresse inconnue |

```twig
{{ geo_distance(here, store.position)|format_distance }}
<li {{ geo_attributes(store.position, 3) }}>{{ store.name }}</li>
```

Sans locale, `format_distance` utilise la locale courante du `LocaleSwitcher` de Symfony — celle de la requête, ou celle
que fixe `runWithLocale()` —, et la locale par défaut de PHP seulement quand l'application désactive le traducteur. Une sous-requête
dans une autre langue laisse derrière elle la locale par défaut de PHP ; le `LocaleSwitcher` revient à la locale de la
page, de sorte que le reste de la page garde ses chiffres.

`format_distance` construit un formateur de nombres par locale et garde ceux de 64 locales au plus : les locales tirées
des requêtes ne peuvent donc pas faire croître la mémoire d'un worker qui vit d'une requête à l'autre.

## Floutage et pays du visiteur

`geo_blur` publie une position comme le milieu de sa cellule, le même pour toutes les positions de la cellule, pour que
des pages relues sans cesse ne la précisent jamais : `{{ geo_attributes(member.position|geo_blur(1000)) }}`. Arrondir
les décimales, comme le fait `geo_attributes(position, 2)`, fait aussi des cellules, mais plus étroites près des pôles.

`geo_visitor_country()` lit le service `VisitorCountry`, inscrit quand `ip_locator` nomme une base MaxMind ou une clé
ipstack. Voir [Géocodage](geocoding.md#le-pays-du-visiteur).

## schema.org

| Fonction | Donne |
|---|---|
| `geo_schema(coordinates)` | Les coordonnées sous forme de `GeoCoordinates` de schema.org, ou `null` |

Les données se composent en un document JSON-LD affiché par le gabarit :

```twig
<script type="application/ld+json">{{ data|json_encode(constant('JSON_UNESCAPED_SLASHES') b-or constant('JSON_UNESCAPED_UNICODE') b-or constant('JSON_HEX_TAG'))|raw }}</script>
```

`JSON_HEX_TAG` écrit `<` et `>` sous forme d'échappements : aucune valeur ne peut donc fermer l'élément script.
