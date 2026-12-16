<!-- phil-dev source-sha256=3f918e733aa9ae83e5beedf6c33f06713d024481bee6f8bdcf92d419818d6520 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/route-access-check-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.3.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation` et `symfony/routing` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/route-access-check` 0.3.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.0-alpha - 2026-12-11

### Modifié

- Accepte `phil/route-access-check` 0.3.0-alpha, sortie le même jour, ainsi que 0.2.

### Ajouté

- La revue de production de phil/route-access-check dans les environnements de `production.environments`, `prod` par
  défaut et parmi ceux d'`environments` : le mode débogage, le profileur et ses routes, les source maps de
  `production.public_directory`, les routes de `production.api_documentation_paths`, une plage `trusted_proxies` de
  toutes les adresses. `ProductionReviewPass` lit le profileur et les mandataires de confiance,
  `ProductionSettingsFactory` construit les réglages quand la commande s'exécute.
- Les revues de l'application, qui implémentent `RouteCollectionReview`, reçoivent par autoconfiguration l'étiquette
  `phil_route_access_check.review` ; `PhilRouteAccessCheckBundle::REVIEW_TAG`.

## 0.2.0-alpha - 2026-12-08

### Modifié

- `--strict` échoue aussi sur un `access_control` sans refus par défaut, que phil/route-access-check signale parmi les
  avertissements.
- Exige `phil/route-access-check` 0.2.0-alpha, publiée en même temps que cette version ; les versions antérieures ne
  sont plus acceptées.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `PhilRouteAccessCheckBundle` et la configuration `phil_route_access_check` : les environnements dans lesquels la
  vérification est enregistrée (`dev` et `test` par défaut, rien dans les autres), le fichier de référence, l'option de
  route publique, les classes d'attributs lues comme vérifications, et les noms et les chemins de routes ignorés.
- `SecurityMapPass` : les pare-feu et les entrées d'`access_control` lus de la carte des pare-feu, des configurations
  des pare-feu et de la carte d'accès que construit SecurityBundle, leurs correspondances de requêtes relues en valeurs
  simples et toute autre correspondance gardée comme son identifiant de service ; les classes des services de
  contrôleurs dont l'identifiant n'est pas leur classe.
- `CheckRouteAccessCommand`, `phil:route-access:check` : les formats `text`, `json`, `github` et `junit`, `--baseline`,
  `--generate-baseline`, `--only-problems` et `--strict` ; code de sortie 1 pour un échec non toléré, 2 pour un format
  inconnu ou un fichier de référence illisible.
- Les services de la vérification, les détecteurs étiquetés `phil_route_access_check.detector` et les formats étiquetés
  `phil_route_access_check.formatter`, les deux par autoconfiguration.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
