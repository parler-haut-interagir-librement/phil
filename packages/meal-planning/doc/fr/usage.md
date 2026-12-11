<!-- phil-dev source-sha256=d5e27f15f3fcce7c38852bdb499cf9fc79f601eb183ad53f8656d8703926b24f -->
# Utilisation

Un `MealPlan` garde les repas d'un événement. Il est toujours valide : chaque changement rend un nouveau plan, ou lance
`InvalidMealPlan` avec la place de la partie qui enfreint une règle, comme `intakes[3]`.

## Plats

Un plat est une recette : les portions qu'elle donne, ses ingrédients en grammes, millilitres ou pièces entiers, les
allergènes qu'il contient, ceux qu'il peut contenir en traces, et les régimes auxquels il convient.

```php
$stew = Dish::of('stew', 'Beef stew', 4, [
    Ingredient::of('Beef', 800, QuantityUnit::Gram),
    Ingredient::of('Carrot', 3, QuantityUnit::Piece),
], allergens: [Allergen::Celery], traces: [Allergen::Peanuts], diets: [Diet::Halal]);
```

La cuisine déclare les allergènes : la bibliothèque ne les devine jamais d'après les ingrédients. Un allergène que
contient un plat n'est pas gardé de nouveau comme trace. Un plat déclaré pour un régime plus strict convient aux plus
souples : végane implique végétarien, pescétarien et sans porc ; végétarien implique pescétarien et sans porc ;
pescétarien implique sans porc. Halal et casher n'impliquent rien et ne sont impliqués par rien.

`withDish()` ajoute un plat ou remplace le plat du même identifiant ; `withoutDish()` retire un plat qu'aucun menu ne
nomme.

## Menus

Un repas est servi un jour de l'événement, au plus tard son dernier jour, et compte de 1 à 10 services. Un service
nomme d'abord son plat habituel, puis ses autres choix.

```php
$plan = $plan->withMeal(Meal::of('sat-dinner', new DateTimeImmutable('2027-06-12'), 'Saturday dinner', [
    Course::of('Main', ['stew', 'dal']),
    Course::of('Dessert', ['cake']),
]));
```

À chaque service, chaque invité reçoit le premier plat sûr pour lui. Quand aucun ne l'est, la cuisine prépare son
assiette à part.

## Déclarations

Ce qu'un invité déclare est un `Intake` : son identifiant opaque, ses `Needs` et les repas qu'il prend, ou `null` pour
tous les repas. Le plan ne prend que ce que demande son `IntakePolicy` ([Vie privée](privacy.md)).

```php
$plan = $plan->withIntake(Intake::of('u-104', Needs::of([Allergen::Peanuts], avoidTraces: true), ['sat-dinner']));
```

`withIntake()` remplace la déclaration précédente de l'invité ; `withoutIntake()` la retire.

## La feuille de cuisine

`kitchenSheet()` donne, pour chaque repas dans l'ordre du plan, le nombre d'invités et chaque service : les portions
de chaque plat, avec ses ingrédients mis à leur échelle et arrondis vers le haut, et les assiettes à préparer à part,
comptées par besoins. Un plat que personne ne reçoit compte zéro. Aucun invité n'est nommé.

`headcount()` donne le nombre d'invités qui prennent un repas.

## Les étiquettes du service

`serviceLabels()` donne, pour un repas, une `ServiceLabel` par invité qui a des besoins, dans l'ordre de leurs
identifiants : les allergènes à tenir loin de son assiette, si leurs traces aussi, ses régimes, et son plat à chaque
service, `null` pour une assiette préparée à part. Une application les imprime, ou les montre au service.

## La liste d'achats

`shoppingList()` additionne les ingrédients de chaque plat à chaque repas, mis à l'échelle de ses portions à ce repas,
par nom sans casse et par unité, triés par nom. Les assiettes à part sont à ajouter par la cuisine.

## Stockage

`MealPlanJson::encode()` écrit le plan en JSON, pour une colonne ; `decode()` le relit strictement et refuse une clé
inconnue, un mauvais type ou une règle enfreinte avec sa place. Un plan rangé fait au plus 8 Mio, refusé avant d'être
lu.
