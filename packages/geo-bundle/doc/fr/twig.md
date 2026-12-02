<!-- phil-dev source-sha256=5b6d976aec4d6c7d9b94f3c9dfca1f5564ed07021b97a2c4486971b153b6fc88 -->
# Twig

| Nom | Genre | Donne |
|---|---|---|
| `geo_distance(from, to)` | fonction | La `Distance` entre deux `Coordinates` ; `null` quand l'une manque |
| `format_distance(locale = null, system = 'metric')` | filtre | `850 m`, `12,3 km` en `fr_CA` ; `7.7 mi` avec `imperial` ; vide pour `null` |
| `geo_attributes(position, decimals = 7)` | fonction, HTML sûr | Les attributs d'un lieu que trie le contrôleur `distance-sort` : sa cible et sa position, avec ce nombre de décimales |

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

## schema.org

| Fonction | Donne |
|---|---|
| `geo_schema(coordinates)` | Les coordonnées sous forme de `GeoCoordinates` de schema.org, ou `null` |

Les données se composent en un document JSON-LD affiché par le gabarit :

```twig
<script type="application/ld+json">{{ data|json_encode(constant('JSON_UNESCAPED_SLASHES') b-or constant('JSON_UNESCAPED_UNICODE') b-or constant('JSON_HEX_TAG'))|raw }}</script>
```

`JSON_HEX_TAG` écrit `<` et `>` sous forme d'échappements : aucune valeur ne peut donc fermer l'élément script.
