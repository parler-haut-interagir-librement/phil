<!-- phil-dev source-sha256=21f3ac655d948adbf3ca2da4fa58f20ad5a7556ddd90ee2ed69a4f4f882c22f4 -->
# Référence

## Classes

| Classe | Rôle |
|---|---|
| `Phil\RouteAccessCheckBundle\PhilRouteAccessCheckBundle` | Le bundle : la configuration, les services, les passes de compilation ; `DETECTOR_TAG`, `FORMATTER_TAG`, `REVIEW_TAG`, `SECURITY_MAP`, `CONTROLLER_CLASSES` |
| `Phil\RouteAccessCheckBundle\Infrastructure\DependencyInjection\ProductionReviewPass` | Dit aux réglages de production si le profileur est activé et quels mandataires sont de confiance |
| `Phil\RouteAccessCheckBundle\Infrastructure\DependencyInjection\ProductionSettingsFactory` | Construit les réglages de production quand la commande s'exécute : `create()` |
| `Phil\RouteAccessCheckBundle\Infrastructure\DependencyInjection\SecurityMapPass` | Lit les pare-feu, les entrées `access_control` et les classes de contrôleur dans des paramètres |
| `Phil\RouteAccessCheckBundle\Infrastructure\Console\CheckRouteAccessCommand` | `phil:route-access:check` ; `DEFAULT_BASELINE` |

## Services

| Identifiant | Classe |
|---|---|
| `Phil\RouteAccessCheck\RouteAccessChecker` | La vérification |
| `Phil\RouteAccessCheck\RouteReader`, `Phil\RouteAccessCheck\ControllerLocator`, `Phil\RouteAccessCheck\IgnoreList` | Ce avec quoi elle lit les routes, et ce qu'elle met de côté |
| `Phil\RouteAccessCheck\Security\SecurityMap` | La configuration de sécurité |
| `Phil\RouteAccessCheck\Detector\SecurityAttributeDetector`, `PublicRouteDetector`, `SecurityConfigDetector` | Les détecteurs, étiquetés |
| `Phil\RouteAccessCheck\Format\TextFormatter`, `JsonFormatter`, `GitHubFormatter`, `JunitFormatter` | Les formats, étiquetés |
| `Phil\RouteAccessCheck\Production\ProductionSettings`, `Phil\RouteAccessCheck\Production\ProductionReview` | La revue de production, étiquetée ; dans les environnements de `production.environments` seulement |
| `Phil\RouteAccessCheckBundle\Infrastructure\Console\CheckRouteAccessCommand` | La commande, étiquetée `console.command` |

Tous n'existent que dans les environnements de `phil_route_access_check.environments`.

## Étiquettes

| Étiquette | Sur | Autoconfigurée à partir de |
|---|---|---|
| `phil_route_access_check.detector` | les détecteurs qu'interroge la vérification | `Phil\RouteAccessCheck\Contract\AccessRuleDetector` |
| `phil_route_access_check.formatter` | les formats de `--format` | `Phil\RouteAccessCheck\Contract\ReportFormatter` |
| `phil_route_access_check.review` | les revues de l'application dans son ensemble | `Phil\RouteAccessCheck\Contract\RouteCollectionReview` |

## Paramètres

| Paramètre | Valeur |
|---|---|
| `phil_route_access_check.security_map` | Les pare-feu et les entrées `access_control`, tels que les prend `SecurityMap::fromArray()` |
| `phil_route_access_check.controller_classes` | La classe de chaque service de contrôleur dont l'identifiant n'est pas sa classe |
