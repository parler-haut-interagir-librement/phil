<!-- phil-dev source-sha256=36f7d0acf36c5a2efecfee9b922f8e4d59998df3c9d7c760c8c4dfa48ce461c4 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `MealPlan` | Le plan valide d'un événement : plats, repas, politique et déclarations ; ses changements, sa feuille de cuisine, ses étiquettes, sa liste d'achats et sa purge. |
| `Dish` | Une recette : portions, ingrédients, allergènes, traces et régimes ; si elle est sûre pour des besoins. |
| `Ingredient` | Un ingrédient d'une recette en grammes, millilitres ou pièces entiers. |
| `Quantity` | Une quantité d'un ingrédient à préparer ou à acheter. |
| `QuantityUnit` | Grammes, millilitres ou pièces. |
| `Meal` | Un repas un jour de l'événement, et ses services. |
| `Course` | Un service : son plat habituel, puis ses autres choix. |
| `Allergen` | Les quatorze allergènes de l'annexe européenne, avec les valeurs de phil/qr-menu. |
| `Diet` | Un régime que suit un invité et auquel convient un plat, et ceux qu'il implique. |
| `Needs` | Ce qu'un invité ne peut ou ne veut pas manger : allergènes, traces, régimes. |
| `Intake` | Ce qu'un invité déclare : ses besoins et les repas qu'il prend. |
| `IntakePolicy` | Ce que l'organisateur demande, et rien de plus. |
| `View\KitchenMeal` | Un repas tel que le lit la cuisine : invités et services, en nombres. |
| `View\KitchenCourse` | Un service tel que le prépare la cuisine : portions et assiettes à part. |
| `View\Portion` | Les portions d'un plat à un service, et leurs ingrédients. |
| `View\Substitute` | Des assiettes à part pour certains besoins : combien. |
| `View\ServiceLabel` | L'étiquette de l'assiette d'un invité à un repas. |
| `Format\MealPlanJson` | La forme rangée d'un plan, en JSON ou en tableau. |
| `Exception\MealPlanningException` | Chaque exception que lance la bibliothèque. |
| `Exception\InvalidMealPlan` | Un plan, une de ses parties ou une forme rangée qui enfreint une règle, avec la place et la raison. |
| `Exception\UnknownEntry` | Un changement ou une recherche qui nomme un plat ou un repas que le plan n'a pas. |
