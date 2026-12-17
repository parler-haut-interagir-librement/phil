<!-- phil-dev source-sha256=a88e45a7945ecccf6b1937e267480656f5d789fb51dcea3a0fa75c04d722e0a3 -->
# Référence

| Type | Genre | Rôle |
|---|---|---|
| `Phil\SitemapBundle\PhilSitemapBundle` | `AbstractBundle` | La configuration `phil_sitemap` et les services |
| `…\Infrastructure\DependencyInjection\SitemapServices` | `final class` | Enregistre les services et l'étiquette des fournisseurs |
| `…\Contract\ImageVisibility` | interface | `isPublic(string $location)` : si une image, par son adresse, peut encore être listée |
| `…\Contract\ExcludableFromSitemap` | interface | `isExcludedFromSitemap()` : une page publiée que l'équipe éditoriale a retirée du plan de site |
| `…\Infrastructure\Sitemaps` | `final readonly class` | Construit le plan de site : les fournisseurs, puis l'événement, chaque page passant par `PublicImages` |
| `…\Infrastructure\PublicImages` | `UrlContainer` | Garde de chaque page les images que chaque `ImageVisibility` tient pour publiques |
| `…\Infrastructure\PopulateSitemap` | événement | `urls`, `section`, `addRecord($record, $url, $section)` |
| `…\Infrastructure\SitemapRecords` | `final class` | `add($urls, $record, $url, $section)` : la page d'une fiche, sauf si son `HasIndexingConsent` ou son `ExcludableFromSitemap` la garde hors du plan de site |
| `…\Infrastructure\Routing\RouteUrlProvider` | `UrlProvider` | L'option `sitemap` des routes |
| `…\Infrastructure\Routing\InvalidRouteOption` | `InvalidArgumentException` | Une option de route qui ne produit aucune page |
| `…\Infrastructure\Http\SitemapController` | contrôleur | `index($request)` et `file($request, $name)`, avec leurs en-têtes de cache |
| `…\Infrastructure\Http\RobotsController` | contrôleur | `/robots.txt` : les groupes, puis la ligne `Sitemap` de l'hôte demandé |
| `…\Infrastructure\Console\DumpSitemapsCommand` | commande | `phil:sitemap:dump` |

## Services

| Identifiant | Quand |
|---|---|
| `Phil\SitemapBundle\Infrastructure\Routing\RouteUrlProvider` | Avec `route_options` ; chaque fournisseur autoconfiguré est étiqueté après lui |
| `Phil\SitemapBundle\Infrastructure\Sitemaps` | Toujours ; public |
| `Phil\SitemapBundle\Infrastructure\Http\SitemapController` | Toujours ; public |
| `Phil\SitemapBundle\Infrastructure\Http\RobotsController` | Toujours ; public |
| `Phil\SitemapBundle\Infrastructure\Console\DumpSitemapsCommand` | Toujours |

## Constantes

| Constante | Valeur |
|---|---|
| `SitemapServices::PROVIDER_TAG` | `phil_sitemap.url_provider` |
| `SitemapServices::IMAGE_VISIBILITY_TAG` | `phil_sitemap.image_visibility` |
| `SitemapServices::MAX_PER_FILE` | `50000` |
| `RobotsController::ROUTE` | `phil_sitemap_robots` |
| `SitemapController::INDEX_ROUTE` | `phil_sitemap_index` |
| `SitemapController::FILE_ROUTE` | `phil_sitemap_file` |

Les types de pages et de sections sont ceux de `phil/sitemap` : voyez sa référence.
