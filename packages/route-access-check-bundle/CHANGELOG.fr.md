<!-- phil-dev source-sha256=8572abe515e784341bdafd3b75074413f46c470ee1ccbb43a67371e73314fc58 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/route-access-check-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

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
