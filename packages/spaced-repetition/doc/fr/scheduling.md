<!-- phil-dev source-sha256=bfc9cb6a5fc0749a157bd5da8776e4f5c07a31de6f1ce63d91c3db34ee6c7cfa -->
# Planification

`Scheduler` transforme une réponse en un nouveau calendrier. Une carte est dans l'un de quatre états :

| État | Signifie | Étape | Vient à échéance |
|---|---|---|---|
| `New` | jamais révisée | aucune | tout de suite |
| `Learning` | traverse les étapes d'apprentissage | l'indice de son étape | après l'attente de l'étape |
| `Review` | suit un calendrier en jours | aucune | après son intervalle |
| `Relearning` | oubliée, traverse les étapes de réapprentissage | l'indice de son étape | après l'attente de l'étape |

Quel que soit l'état, chaque révision met à jour le modèle de mémoire — stabilité et difficulté — comme
[l'algorithme](algorithm.md) le décrit ; l'état décide seulement du moment où la carte revient.

## Les étapes

`Parameters::$learningSteps` (une et dix minutes par défaut) sont les attentes d'une carte nouvelle ;
`$relearningSteps` (dix minutes) celles d'une carte oubliée en révision. Chaque étape dure de 1 à 86 399 secondes, moins
d'une journée ; il y en a dix au plus.

| Réponse | Sur une étape |
|---|---|
| Again | retour à la première étape |
| Hard | reste sur son étape : la moyenne des deux premières étapes sur la première, une fois et demie plus long quand il n'y a qu'une étape (plafonné sous une journée), l'attente propre de l'étape sinon |
| Good | l'étape suivante, ou la carte passe en révision après la dernière |
| Easy | la carte passe en révision tout de suite |

Sans étapes, chaque réponse donne à une carte un intervalle en jours. Quand les étapes sont raccourcies alors qu'une
carte se trouve sur une étape qui n'existe plus, la carte se trouve sur la dernière étape restante.

Une carte en révision qui reçoit Again compte un oubli et entre dans ses étapes de réapprentissage ; sans étapes de
réapprentissage, elle reste en révision avec l'intervalle de sa stabilité réduite.

## Les intervalles

Une carte qui passe en révision ou y reste vient à échéance après l'intervalle auquel sa probabilité de rappel atteint
`desiredRetention` (0,9 par défaut), arrondi en jours entiers, d'un jour à `maximumInterval` (36 500 jours par défaut).

Une rétention plus basse donne des intervalles plus longs et moins de révisions, au prix de plus d'oubli ; de 0,7 à
0,99 sont acceptés.

## La dispersion

Avec `enableFuzz` activé (la valeur par défaut), un intervalle de trois jours ou plus est dispersé autour de sa valeur
pour que des cartes apprises ensemble ne viennent pas toutes à échéance le même jour. La dispersion est d'un jour, plus
15 % des jours de 2,5 à 7, 10 % des jours de 7 à 20 et 5 % des jours au-delà : un intervalle de dix jours tombe entre 8
et 12 jours, un de cent jours entre 93 et 107. Un intervalle dispersé ne tombe jamais sous deux jours ni au-dessus de
l'intervalle maximal.

L'endroit où l'intervalle atterrit dans sa dispersion vient d'une `FuzzSourceInterface` ; la valeur par défaut,
`HashedFuzz`, calcule l'empreinte de l'identifiant de la carte et de son numéro de révision. La même révision de la
même carte atterrit toujours le même jour, sur tous les serveurs.

## Les révisions du même jour

Une révision moins d'une journée après la précédente — une étape d'apprentissage, une carte révisée deux fois dans une
séance — utilise la formule du même jour de FSRS-6 quand `enableShortTerm` est activé (la valeur par défaut).
Désactivé, elle utilise la formule à long terme sans temps écoulé, ce qui laisse la stabilité inchangée après un
rappel.

Une révision datée d'avant la dernière révision de la carte, comme une horloge décalée peut en donner, compte comme
aucun temps écoulé.

## L'aperçu des réponses

```php
foreach ($scheduler->preview($card, $now) as $value => $outcome) {
    $label = $formatter->wait($outcome->waitSeconds());   // « 1 min », « 6 min », « 10 min », « 8 days »
}
```

L'aperçu est indexé par la valeur de la réponse, de 1 (Again) à 4 (Easy) ; chaque entrée est le résultat que cette
réponse donnerait, sans rien stocker.

## La probabilité de rappel

`retrievability($card, $now)` donne la probabilité que l'apprenant se rappelle la carte maintenant, à partir des jours
fractionnaires depuis sa dernière révision ; `null` pour une carte nouvelle. Elle convient à un affichage de « force de
la mémoire » et à l'ordre de la file.

## Faire oublier une carte

`forget($card, $now)` remet une carte à nouvelle, à échéance tout de suite, sans mémoire ; ses nombres de révisions et
d'oublis restent. Elle convient à un apprenant qui réinitialise une carte, ou à une carte dont le contenu a changé au
point d'être méconnaissable.

## La file d'une séance

`ReviewQueue::due($cards, $now, $reviewLimit, $newLimit)` ordonne les cartes d'une séance :

1. les cartes en apprentissage et en réapprentissage qui sont échues, la plus tôt échue d'abord ;
2. les cartes en révision qui sont échues, la plus basse probabilité de rappel d'abord — celle dont l'oubli est le plus
   probable —, jusqu'à `reviewLimit` (200 par défaut) ;
3. les cartes nouvelles, dans l'ordre donné, jusqu'à `newLimit` (20 par défaut).

Les cartes en apprentissage ne sont jamais coupées : elles sont au milieu de leurs étapes. Les égalités se règlent par
la plus tôt échue, puis par l'identifiant comparé en octets. Les cartes pas encore échues sont laissées de côté. Un
appel lit au plus 100 000 cartes par défaut, une borne que le constructeur fixe de 1 à 1 000 000.

Un apprenant qui saute des jours ne perd rien d'autre qu'un peu de rappel : aucune série ne se brise, aucune carte
n'est pénalisée d'être en retard. Une carte en retard est révisée comme toute autre, et un rappel après une longue
attente fait croître sa stabilité le plus.

## Rejouer les journaux

`replay($cardId, $createdAt, $logs)` part d'une carte nouvelle créée à `$createdAt` et applique la réponse de chaque
journal à son instant, sous les paramètres du planificateur. Après l'optimisation de nouveaux poids pour un apprenant,
rejouer les journaux de chaque carte donne le calendrier que ces poids auraient donné. Les journaux doivent appartenir à
la carte et venir dans l'ordre de leurs révisions, aucun avant `$createdAt` ; un rejeu lit au plus 100 000 journaux par
défaut.
