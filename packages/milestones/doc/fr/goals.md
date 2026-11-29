<!-- phil-dev source-sha256=2dae8b0269e52c5765bfb748f60f664dbe8e69a686be77a558c05031db800039 -->
# Buts et jalons

## Un but

`Goal` porte un identifiant, le type de son compteur et de 1 à 200 jalons. Il les ordonne du seuil le plus bas au plus
haut ; les jalons d'un même seuil gardent l'ordre où ils ont été donnés. Deux jalons d'un même but ne partagent jamais
un identifiant.

Un but ne garde aucun état : chaque appel reçoit la valeur du compteur et les `Unlocks` conservés, et retourne ce qu'il
faut conserver. Un but construit une seule fois sert toutes les requêtes.

## Le compteur

La bibliothèque compare des nombres entiers de 0 ou plus. `CounterKind` dit à l'application, et à ses pages, ce qu'ils
signifient :

| Type | Le compteur | Exemple |
|---|---|---|
| `Amount` | Un montant dans la plus petite unité de sa devise | 500000 pour 5 000,00 |
| `People` | Un nombre de personnes | donateurs, inscriptions, apprenants inscrits |
| `Day` | Le jour du but | `Counter::dayOf($start, $now)` |
| `Entered` | Une valeur qu'un administrateur saisit | heures apprises ensemble, pages lues |

`Counter::dayOf()` compte les jours civils dans le fuseau horaire du début : 0 avant le début, 1 du début à la fin de ce
jour, 2 le lendemain, quelle que soit la durée d'une journée lors d'un changement de décalage. Un jalon de jour à 3 se
débloque le troisième jour du but.

Un compteur négatif est refusé avec `InvalidMilestone`.

## Un jalon

`Milestone` porte :

- un identifiant : une lettre minuscule ou un chiffre, puis jusqu'à 63 lettres minuscules, chiffres, `-` ou `_` ;
  l'application garde le titre, le texte et la récompense du jalon sous cet identifiant ;
- un seuil de 1 ou plus, dans l'unité du compteur, atteint quand le compteur lui est égal ou supérieur ;
- la façon dont il se débloque, `Unlock::Automatic` par défaut, ou `Unlock::ByAdministration` ;
- si le public le voit avant son déblocage, `Visibility::Published` par défaut, ou `Visibility::Hidden` ;
- ce que devient sa récompense une fois le but fermé, `RewardTerm::Kept` par défaut, ou `RewardTerm::UntilClose`.

`isReachedAt($value)` dit si une valeur atteint le jalon, et `percentAt($value)` à quelle distance elle en est, de 0 à
100, arrondie vers le bas : 100 seulement une fois atteint.

## Le déblocage

Un jalon automatique se débloque dès que `Goal::advance()` voit un compteur qui l'atteint. Un jalon par administration
ne le fait pas : une fois atteint, il attend dans `Progress::awaitingApproval()` qu'un administrateur appelle
`Goal::unlock()`. Un administrateur peut aussi débloquer n'importe quel jalon avant que le compteur l'atteigne.

## La visibilité

Un jalon publié se montre dès le début et peut être le prochain jalon. Un jalon caché est une surprise : il reste hors
de `Progress::visible()`, n'est jamais le prochain jalon, et se montre une fois débloqué.

## La durée des récompenses

Une récompense gardée appartient aux archives du but — une annonce publiée, un chapitre ajouté, un insigne — et reste
après la fermeture du but. Une récompense jusqu'à la fermeture est un avantage du but ouvert — un rabais, un accès
anticipé — et prend fin à la fermeture du but. `Progress::rewards()` donne les récompenses qui tiennent maintenant.
