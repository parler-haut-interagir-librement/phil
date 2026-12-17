<!-- phil-dev source-sha256=4a8c1bfe3a3a06e03e9411ae8935276c442787319f660df5af080c77f8d7c46d -->
# Configuration

Un exemple, avec chaque option ; les valeurs par défaut sont dans le tableau plus bas.

```yaml
phil_sitemap:
    default_section: main
    items_by_set: 10000
    bytes_by_set: 52428800
    dump_directory: '%kernel.project_dir%/public'
    cache_max_age: 86400
    route_options: true
    allow_localhost: false
    precompress: false
    robots:
        groups:
            - { user_agents: ['*'], disallow: ['/admin'] }
    defaults:
        priority: 0.5
        changefreq: weekly
        lastmod: '2026-11-01'
```

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `default_section` | `default` | La section d'une route dont l'option n'en nomme aucune : de 1 à 64 lettres minuscules, chiffres, traits d'union ou soulignés, commençant par une lettre ou un chiffre, sans se terminer par un souligné suivi de chiffres |
| `items_by_set` | `50000` | Le nombre maximal de pages d'un fichier, de 1 à 50 000 ; une section qui en a plus est coupée en parties numérotées |
| `bytes_by_set` | `52428800` | Le nombre maximal d'octets de XML d'un fichier, non compressé, de 1 à 52 428 800 (les 50 Mo du protocole) ; une section qui en a plus est coupée en parties numérotées ([serving-and-dumping.md](serving-and-dumping.md#coupé-en-parties)) |
| `dump_directory` | `%kernel.project_dir%/public` | Là où écrit `phil:sitemap:dump` quand aucun répertoire n'est donné |
| `cache_max_age` | `3600` | Les secondes pendant lesquelles les navigateurs et les caches partagés peuvent garder un plan de site servi ; `0` ne le laisse garder par aucun ([serving-and-dumping.md](serving-and-dumping.md)) |
| `route_options` | `true` | Si les routes qui portent une option `sitemap` produisent des pages |
| `allow_localhost` | `false` | Si les pages peuvent être sur `localhost` ou sous `.localhost` : `true` en développement et en test seulement |
| `precompress` | `false` | Si `phil:sitemap:dump` écrit aussi les copies Brotli, Zstandard ou gzip de chaque fichier XML, par AssetMapper ([serving-and-dumping.md](serving-and-dumping.md#précompressé)) |
| `robots.groups` | `[]` | Les groupes de `/robots.txt` : chacun avec ses `user_agents`, puis les chemins qu'il permet (`allow`) et interdit (`disallow`) ; aucun permet tout ([serving-and-dumping.md](serving-and-dumping.md#robotstxt)) |
| `defaults.priority` | `null` | De 0,0 à 1,0, par pas de 0,1 |
| `defaults.changefreq` | `null` | `always`, `hourly`, `daily`, `weekly`, `monthly`, `yearly` ou `never` |
| `defaults.lastmod` | `null` | `now` — le moment où le conteneur a été construit — ou une date ([pages.md](pages.md#dernière-modification)) |

Les valeurs par défaut sont ce sur quoi se rabat l'option d'une route ; un fournisseur dit ce qu'il sait de ses
propres pages. Une valeur par défaut laissée à `null` n'écrit rien. Une valeur par défaut que les pages ne pourraient
pas prendre — une priorité entre deux pas, un `lastmod` qui n'est ni `now` ni une date — est refusée à la construction
du conteneur, pas à celle du plan de site.


## Localhost en développement et en test

`localhost` et les noms sous `.localhost` sont refusés par défaut, comme `phil/sitemap` les refuse : aucun moteur de
recherche ne les atteint. Un poste de développement et les tests les permettent, de sorte que `/sitemap.xml` et un
vidage avec `--base-url http://localhost:8000` y fonctionnent :

```yaml
when@dev:
    phil_sitemap:
        allow_localhost: true

when@test:
    phil_sitemap:
        allow_localhost: true
```

Les pages des routes, l'index servi et l'index écrit le lisent. Un fournisseur de l'application lit le paramètre de
conteneur `phil_sitemap.allow_localhost` et le passe aux pages qu'il produit : `new Url($loc, allowLocalhost:
$allowLocalhost)`, et de même à `Alternate` et à `Image`. Une adresse IP, `http://127.0.0.1:8000/`, reste refusée.
