<!-- phil-dev source-sha256=75806a8577417ac032be21dae893d474483c733e50c55dd1fc1305a6df451a36 -->
# Points d'extension

Ce qu'une application implémente, écoute, configure ou utilise. Les types de pages et de sections sont ceux de
`phil/sitemap`. Voyez [Pages](pages.md).

## Fournisseurs

Un service qui implémente `Phil\Sitemap\UrlProvider` reçoit par autoconfiguration l'étiquette
`phil_sitemap.url_provider`, avec `after: RouteUrlProvider::class`, pour que les pages des routes viennent en premier.
Un bundle qui étiquette ses fournisseurs à la main nomme `RouteUrlProvider::class` dans le `after` de l'étiquette pour
garder cet ordre. Quand on lui demande une section, un fournisseur peut retourner plus tôt.

## Contrats

| Contrat | Ce qu'il décide |
|---|---|
| `Phil\SitemapBundle\Contract\ImageVisibility` | Si une image peut encore être listée : étiqueté `phil_sitemap.image_visibility` par l'autoconfiguration, interrogé sur chaque image de chaque page ; une image d'un dossier privé quitte le plan de site ([Pages](pages.md#les-images-des-dossiers-privés)) |
| `Phil\SitemapBundle\Contract\ExcludableFromSitemap` | Si l'équipe éditoriale a retiré la page d'une fiche du plan de site, la page restant publiée ([Pages](pages.md#les-pages-retirées-du-plan-de-site-mais-publiées)) |

## Événements

| Événement | Quand | Ce que fait un écouteur |
|---|---|---|
| `Phil\SitemapBundle\Infrastructure\PopulateSitemap` | Après les routes et les fournisseurs, chaque fois qu'un plan de site est construit | Ajoute des pages à `$event->urls`, ou la page d'une fiche par `addRecord()`, laissée de côté quand la personne la garde hors des moteurs de recherche ; `$event->section` est la section demandée, ou `null` pour toutes |

## Options de route

L'option `sitemap` d'une route — `true`, ou `priority`, `changefreq`, `lastmod` et `section` — produit sa page sans
une ligne de PHP ; `route_options: false` les désactive.

## Configuration

| Option | Ce qu'elle étend |
|---|---|
| `default_section` | La section d'une route qui n'en nomme aucune |
| `items_by_set` | Le nombre maximal de pages d'un fichier |
| `bytes_by_set` | Le nombre maximal d'octets de XML d'un fichier |
| `robots` | Les groupes de `/robots.txt` |
| `dump_directory` | Là où écrit `phil:sitemap:dump` |
| `cache_max_age` | Combien de temps un plan de site servi peut rester en cache |
| `defaults` | La priorité, la fréquence de changement et la dernière modification d'une route qui n'en donne aucune |

## Services

| Service | Comment une application l'utilise |
|---|---|
| `Phil\SitemapBundle\Infrastructure\Sitemaps` | Injecté pour construire un plan de site dans le code ; public |
| Les routes `phil_sitemap_index` et `phil_sitemap_file` | Importées là où l'application veut que `/sitemap.xml` soit servi — voyez [Installation](installation.md) |
| La route `phil_sitemap_robots` | Importée là où l'application veut que `/robots.txt` soit servi, avec sa ligne `Sitemap` |
