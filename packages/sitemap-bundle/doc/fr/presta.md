<!-- phil-dev source-sha256=e9bf670dfa8d5095397cbe9918d28158aa10c65e42d58c64e1ff3eeb37763d10 -->
# Venir de PrestaSitemapBundle

| PrestaSitemapBundle | phil/sitemap-bundle |
|---|---|
| `presta_sitemap.defaults` | `phil_sitemap.defaults` |
| `presta_sitemap.default_section` | `phil_sitemap.default_section` |
| `presta_sitemap.items_by_set` | `phil_sitemap.items_by_set` |
| l'option de route `sitemap` | la même option, les mêmes clés : `priority`, `changefreq`, `lastmod`, `section` |
| `SitemapPopulateEvent` | `PopulateSitemap` : `$event->urls` et `$event->section` |
| `$urls->addUrl($url, $section)` | `$urls->add($url, $section)` |
| `UrlConcrete($loc, $lastmod, $changefreq, $priority)` | `Url($loc, $lastmod, ChangeFrequency::…, $priority)` |
| `UrlConcrete::CHANGEFREQ_MONTHLY` | `ChangeFrequency::Monthly` |
| `GoogleMultilangUrlDecorator` | `Url(alternates: [new Alternate('fr', $loc), …])` |
| `GoogleImageUrlDecorator` | `Url(images: [new Image($loc), …])` |
| `presta:sitemaps:dump --gzip` | `phil:sitemap:dump --gzip` |
| `PrestaSitemapBundle/config/routing.yml` | `@PhilSitemapBundle/config/routes.php` |

Un écouteur de `SitemapPopulateEvent` devient un écouteur de `PopulateSitemap`, ou un `UrlProvider`. Une priorité va
par pas de 0,1, et un `changefreq` est une enum : une faute de frappe échoue au lieu d'écrire un plan de site
invalide.

## Ce qui ne se reprend pas

- `--section` n'existe plus : `phil:sitemap:dump` écrit toujours toutes les sections et l'index, et retire les fichiers
  d'une section qui n'a plus de pages.
- `defaults` ne vaut que pour les routes. Une page d'un `UrlProvider` ou d'un écouteur dit elle-même sa priorité, sa
  fréquence et sa date, ou n'en écrit aucune.
- `--base-url` change l'adresse des fichiers dans l'index, pas celle des pages : celles-ci viennent du routeur et des
  fournisseurs. Réglez `framework.router.default_uri` pour les deux.
