<!-- phil-dev source-sha256=b9ded7b3b8bb8579986f0bcb96ee4d2e92ce4f6974f1603a1b06a324f9cf785f -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `PhilSitemapBundle`, `SitemapServices` | Les valeurs par défaut, chaque option, les services et leurs étiquettes, l'autoconfiguration, ce que la configuration refuse |
| `RouteUrlProvider`, `Sitemaps`, `PopulateSitemap` | `true` et chaque clé, les valeurs par défaut, `now` comme construction du conteneur, le même un jour plus tard, une date dans le fuseau horaire de l'horloge, les routes localisées et leurs variantes, une seule section, l'événement, chaque mauvaise option, une route qui a besoin de paramètres ; les pages des routes avant celles d'un fournisseur qui a sa propre priorité |
| `PublicImages`, `SitemapRecords` | Les images d'une galerie devenue privée quittent sa page, même encore publiées, chez les fournisseurs et les écouteurs ; chaque visibilité interrogée ; une page publiée que l'équipe éditoriale a retirée |
| `SitemapController`, `DumpSitemapsCommand` | Des fichiers coupés à leurs octets, l'index qui nomme chaque partie, le bilan qui dit quelle limite a coupé une partie |
| `RobotsController` | Les groupes, un `Disallow` vide, la ligne `Sitemap` de l'hôte demandé, ou de l'index écrit sans les routes, sous le chemin de base |
| Une application complète | FrameworkBundle, des routes avec l'option, un fournisseur et un écouteur : l'index, une section, une section localisée, des parties numérotées, des images, celles d'un dossier privé laissées de côté, `lastmod: now` et son `ETag` les mêmes un jour plus tard, `robots.txt` sur deux hôtes, des `404`, et l'écriture avec `--gzip`, `--base-url` et l'URL de base du routeur, les anciens fichiers supprimés |

```sh
vendor/bin/phpunit packages/sitemap-bundle/tests
```

## Bancs d'essai

`RouteUrlProviderBench` construit les pages de 60 à 3 000 routes, avec un routeur rechargé et avec un routeur déjà
chargé. Depuis la racine du monodépôt :

```sh
composer bench -- packages/sitemap-bundle/tests/Benchmark
```
