<!-- phil-dev source-sha256=31f230e910b6357214d92adab6d8a06e563e766b3cdc3c45131da17a6e64b00c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/meal-planning` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-15

### Ajouté

- `MealPlan` : les plats, repas, politique et déclarations d'un événement, toujours valides — chaque menu nommant les
  plats du plan et servi au plus tard le dernier jour, chaque déclaration ne portant que ce que demande la politique et
  nommant les repas du plan, chaque identifiant une fois — ; au plus 500 plats, 100 repas et 10 000 invités. Plats,
  repas et déclarations ajoutés ou remplacés par identifiant.
- `Dish`, `Ingredient`, `Quantity` et `QuantityUnit` : des recettes en grammes, millilitres ou pièces entiers, mises à
  l'échelle des portions et arrondies vers le haut ; les allergènes et les traces que déclare la cuisine, et les
  régimes auxquels convient un plat.
- `Allergen` : les quatorze allergènes de l'annexe européenne, qui couvrent les allergènes prioritaires de Santé
  Canada, avec les valeurs de phil/qr-menu. `Diet` : végétarien, végane, pescétarien, sans porc, halal et casher, le
  plus strict impliquant les plus souples.
- `Meal` et `Course` : des menus, chaque service son plat habituel puis ses autres choix ; chaque invité reçoit le
  premier plat sûr pour lui, ou une assiette à part.
- `Needs`, `Intake` et `IntakePolicy` : des listes fermées sans texte libre ; la politique ne demande rien par défaut et
  refuse ce qu'elle ne demande pas (Loi 25).
- La feuille de cuisine (`View\KitchenMeal`, `KitchenCourse`, `Portion`, `Substitute`) : des nombres seulement, jamais
  un invité. Les étiquettes du service (`View\ServiceLabel`) : une par invité qui a des besoins, pour son assiette. La
  liste d'achats.
- La purge après l'événement (`isDueForPurge()`, 30 jours par défaut, et `purged()`, qui garde les menus), l'export
  (`intake()`) et l'effacement (`withoutIntake()`, sans danger à relancer).
- `MealPlanJson` : la forme rangée d'un plan, stricte, chaque erreur avec sa place ; au plus 8 Mio, refusée avant
  d'être lue.
- `MealPlanningException`, `InvalidMealPlan`, qui nomme la place, et `UnknownEntry`.
- La cible de fuzzing `meal-planning-json`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
