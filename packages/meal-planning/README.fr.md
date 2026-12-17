<!-- phil-dev source-sha256=ef611ce14ecc3ccf7d5f534ca81ab1e89a843dade93564553746f7417756ebc5 -->
# phil/meal-planning

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/meal-planning/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/meal-planning)

**Planifier les repas d'un événement : menus par service, allergènes et régimes des invités demandés selon le
besoin, portions et liste d'achats pour la cuisine, étiquettes d'assiette pour le service, et chaque déclaration
purgée après l'événement.**

phil/meal-planning est une bibliothèque PHP.

Une fin de semaine de jeu, une retraite, le souper d'un congrès : l'organisateur fixe les menus, les invités disent ce
qu'ils ne peuvent pas manger, et la cuisine doit savoir combien cuisiner et quelles assiettes préparer à part. La
bibliothèque garde le plan d'un événement — ses plats et leurs recettes, ses repas et leurs services, et ce que chaque
invité a déclaré — et donne à chaque lecteur ce sur quoi il agit.

Un service sert son plat habituel, puis ses autres choix dans l'ordre : chaque invité reçoit le premier qui est sûr
pour lui, ou une assiette que la cuisine prépare à part. Un plat est sûr quand il ne contient aucun des allergènes de
l'invité, ni n'en porte de traces quand l'invité évite les traces, et convient à chacun de ses régimes. Les allergènes
sont les quatorze de l'annexe européenne, qui couvrent les allergènes prioritaires de Santé Canada, avec les valeurs
de phil/qr-menu. Les quantités sont des grammes, des millilitres ou des pièces entiers, mis à l'échelle des portions et
arrondis vers le haut.

Ce qu'un invité déclare est personnel, et peut révéler sa santé ou sa religion. L'organisateur ne demande que les
allergènes et les régimes sur lesquels la cuisine peut agir, dans des listes fermées, sans texte libre : une
déclaration qui porte autre chose est refusée. La cuisine lit des nombres, jamais un invité ; le service lit une
étiquette par invité qui a des besoins, pour son assiette seulement. Quelques jours après l'événement, le plan retire
chaque déclaration et garde ses menus.

La bibliothèque ne garde aucun état et ne lit aucune horloge : l'application range le plan, en JSON, et lui donne le
jour.

## État

| Partie | État |
|---|---|
| `MealPlan` : plats, repas et déclarations, toujours valides ; ses changements | Fait |
| `Dish` et `Ingredient` : recettes, allergènes et traces déclarés, régimes et ce qu'ils impliquent | Fait |
| `Meal` et `Course` : menus, le plat habituel puis ses autres choix | Fait |
| `Needs`, `Intake` et `IntakePolicy` : ce qu'un invité déclare, et seulement ce que l'organisateur demande | Fait |
| La feuille de cuisine : portions, ingrédients mis à l'échelle et assiettes à part, comptées par besoins | Fait |
| Les étiquettes du service : ce qu'il faut tenir loin de chaque assiette, et le plat de l'invité à chaque service | Fait |
| La liste d'achats : chaque ingrédient additionné par nom et par unité | Fait |
| La purge après l'événement, l'export et l'effacement de la déclaration d'un invité | Fait |
| `MealPlanJson` : la forme rangée d'un plan, stricte, chaque erreur avec sa place | Fait |
| Un bundle Symfony : stockage, formulaires, étiquettes imprimées, purge planifiée | Hors de ce paquet |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis et installation. |
| [Utilisation](doc/fr/usage.md) | Plats, menus, déclarations, feuille de cuisine, étiquettes, liste d'achats et stockage. |
| [Vie privée](doc/fr/privacy.md) | Ce qui est demandé, qui lit quoi, la purge après l'événement, l'export et l'effacement. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzzing. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/meal-planning
```

```php
use Phil\MealPlanning\{Allergen, Course, Diet, Dish, Ingredient, Intake, IntakePolicy, Meal, MealPlan, Needs, QuantityUnit};

$plan = MealPlan::of('summer-weekend', new DateTimeImmutable('2027-06-13'), new IntakePolicy([Allergen::Peanuts], [Diet::Vegan]))
    ->withDish(Dish::of('stew', 'Beef stew', 4, [Ingredient::of('Beef', 800, QuantityUnit::Gram)], traces: [Allergen::Peanuts]))
    ->withDish(Dish::of('dal', 'Red lentil dal', 6, [Ingredient::of('Lentils', 500, QuantityUnit::Gram)], diets: [Diet::Vegan]))
    ->withMeal(Meal::of('sat-dinner', new DateTimeImmutable('2027-06-12'), 'Saturday dinner', [Course::of('Main', ['stew', 'dal'])]))
    ->withIntake(Intake::of('u-104', Needs::of(diets: [Diet::Vegan])));

$plan->kitchenSheet();               // portions and ingredients per dish, plates made apart: counts only
$plan->serviceLabels('sat-dinner');  // u-104: vegan, Main: dal
$plan->shoppingList();               // Lentils 84 g
```

## Prérequis

PHP 8.5 ou une version plus récente, avec l'extension mbstring.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
