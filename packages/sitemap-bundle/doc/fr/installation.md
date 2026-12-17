<!-- phil-dev source-sha256=72b22b194470d0405c4e3abce6021f2dd7cadb04dd983218ec1c874d2b2470ab -->
# Installation

## Prérequis

| Paquet | Version | Sert à |
|---|---|---|
| PHP | 8.5 ou plus récent, avec zlib | `--gzip` |
| `phil/sitemap` | ^0.1 | Les pages, les sections et les fichiers, le XML |
| `symfony/routing`, `symfony/http-foundation`, `symfony/http-kernel` | ^8.2 | L'option de route, le plan de site servi |
| `symfony/console` | ^8.2 | `phil:sitemap:dump` |
| `symfony/clock`, `psr/clock` | | `lastmod: now`, lu à la construction du conteneur |
| `psr/event-dispatcher` | ^1.0 | `PopulateSitemap` |
| `symfony/config`, `symfony/dependency-injection` | ^8.2 | La configuration et les services |

## Enregistrer

```php
// config/bundles.php
return [
    // ...
    Phil\SitemapBundle\PhilSitemapBundle::class => ['all' => true],
];
```

## Routes

Le plan de site servi a besoin des routes du bundle ; un site qui ne fait qu'écrire son plan de site en fichiers peut
les omettre.

```yaml
# config/routes/phil_sitemap.yaml
phil_sitemap:
    resource: '@PhilSitemapBundle/config/routes.php'
```

| Route | Chemin |
|---|---|
| `phil_sitemap_index` | `/sitemap.xml` |
| `phil_sitemap_file` | `/sitemap.{name}.xml` |

Pour un site dont le serveur Web sert les fichiers écrits depuis `public/`, ce sont eux qui répondent en premier :
Symfony n'est pas atteint.

`/robots.txt` a sa propre route, importée par un site qui n'a pas de `public/robots.txt` :

```yaml
# config/routes/phil_sitemap.yaml
phil_sitemap_robots:
    resource: '@PhilSitemapBundle/config/robots.php'
```

| Route | Chemin |
|---|---|
| `phil_sitemap_robots` | `/robots.txt` |
