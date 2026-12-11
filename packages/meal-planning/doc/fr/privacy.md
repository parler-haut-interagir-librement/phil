<!-- phil-dev source-sha256=cc48477327f4d157e6cfce1fd4b5cbbb99ee7f4e433f4de661614cb56cf6f07a -->
# Vie privée

Une déclaration est un renseignement personnel, et ses besoins peuvent révéler la santé ou la religion d'un invité. La
bibliothèque ne recueille que ce que la politique demande, ne montre à chaque lecteur que sa part, et ne la garde pas
plus longtemps que l'événement l'exige (Loi 25, art. 5 et 23).

## Ce qui est demandé

`IntakePolicy` liste les allergènes et les régimes que l'organisateur demande, et s'il demande ce qu'il en est des
traces. Par défaut, elle ne demande rien : chacun est listé exprès, parce que la cuisine peut agir dessus. Une
déclaration qui porte autre chose est refusée plutôt que gardée, comme l'est une nouvelle politique qu'une déclaration
déjà donnée enfreindrait : l'invité déclare de nouveau d'abord.

`Needs` ne tient que des listes fermées et un oui ou non : aucun texte libre, aucun diagnostic, aucune gravité, aucune
raison. Un invité est nommé par l'identifiant opaque de l'application, jamais par un nom ou une adresse courriel.

## Qui lit quoi

| Vue | Méthode | Qui la lit | Ce qu'elle montre |
|---|---|---|---|
| Feuille de cuisine | `MealPlan::kitchenSheet()` | La cuisine | Invités par repas, portions par plat, assiettes à part comptées par besoins. |
| Étiquettes du service | `MealPlan::serviceLabels()` | Le service | Pour un repas, chaque invité qui a des besoins : ce qu'il faut tenir loin de l'assiette, et son plat à chaque service. |
| Liste d'achats | `MealPlan::shoppingList()` | Qui fait les achats | Ingrédients et quantités. |

Une combinaison rare de besoins comptée une fois peut encore désigner un invité que la cuisine connaît : l'application
montre la feuille à la cuisine seulement. Quel lecteur reçoit quelle vue relève de l'application, avec ses propres
règles d'accès.

## La purge après l'événement

`isDueForPurge()` dit si un jour tombe le nombre de jours fixé après le dernier jour de l'événement, ou plus tard — 30
par défaut ; le jour est lu là où il a été donné. `purged()` rend le plan sans aucune déclaration : les plats, les
menus et la politique restent, pour l'événement suivant. L'application lance les deux selon son horaire et range le
résultat.

## Export et effacement

`intake()` donne la déclaration d'un invité, pour la lui montrer ou l'exporter à sa demande. `withoutIntake()` la
retire ; un invité qui n'en a pas laisse le plan tel quel, pour qu'un effacement se relance sans danger.
