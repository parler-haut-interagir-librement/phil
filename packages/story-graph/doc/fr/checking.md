<!-- phil-dev source-sha256=10cfc0c7182cfc5295ab8f0181c90a27a2e1160023b1881004a67c2f19fd893d -->
# Vérifier une histoire

`Check\GraphChecker::check($story)` lit le graphe comme si chaque condition pouvait être satisfaite — un nœud est
atteignable quand un chemin de choix y mène — et donne un `Check\Report`. Il s'exécute en temps linéaire dans le nombre
de nœuds et de choix, sans récursion : la plus grande histoire que permettent les limites est donc vérifiée en un seul
appel, et un éditeur peut vérifier une histoire à chaque enregistrement.

```php
use Phil\StoryGraph\Check\GraphChecker;
use Phil\StoryGraph\Check\Severity;

$report = new GraphChecker()->check($story);

if ($report->hasErrors()) {
    foreach ($report->of(Severity::Error) as $finding) {
        // $finding->kind->value, $finding->nodes, $finding->choice, $finding->subject
    }
}
```

## Les constats

| Genre | Gravité | Trouvé quand |
|---|---|---|
| `dead-end` | Error | Un passage ne contient aucun choix : le lecteur ne peut pas le quitter, et ce n'est pas une fin |
| `unknown-variable` | Error | Une condition lit `var.<name>` d'une variable que l'histoire ne déclare pas ; `subject` la nomme |
| `unknown-node` | Error | Une condition lit `visits.<node>` d'un nœud que l'histoire ne contient pas ; `subject` le nomme |
| `unreachable` | Warning | Aucun chemin de choix ne mène au nœud depuis le départ |
| `trap` | Warning | Le nœud est atteignable, mais aucune fin n'est atteignable depuis lui ; non signalé pour une impasse, ni quand l'histoire n'a aucune fin |
| `may-stall` | Warning | Chaque choix du passage porte une condition ou ne peut être pris qu'une fois : le lecteur peut n'en trouver aucun d'ouvert ; un choix sans condition et répétable — un choix de repli, par exemple — lève ce constat |
| `no-ending` | Warning | L'histoire ne contient aucune fin, comme le veut peut-être un carrefour sans fin |
| `cycle` | Notice | Des nœuds se renvoient les uns aux autres, ou un nœud à lui-même : un constat par boucle, ses nœuds dans l'ordre de l'histoire |

Le rapport liste les erreurs, puis les avertissements, puis les avis, chacun dans l'ordre de l'histoire.
`Finding::toArray()` donne un constat en valeurs simples — genre, gravité, nœuds, choix, sujet — pour une API ou un
journal ; les genres sont des codes stables qu'une application traduit. `Report::ofKind()` filtre par genre et
`Report::isClean()` dit si rien n'a été trouvé.

Une boucle est permise : une leçon qui renvoie le lecteur au cas jusqu'à ce qu'il l'ait lu, un carrefour auquel revient
un livre-jeu. Elle est signalée pour que l'auteur le sache, jamais refusée.
