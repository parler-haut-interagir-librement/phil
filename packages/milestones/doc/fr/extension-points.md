<!-- phil-dev source-sha256=aac9c6ea0b23d9ef539fe295a938d51bde639a368740e51df95fb3f069f5c5de -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Conserver les buts et les jalons dans vos propres lignes | Construisez des valeurs `Milestone` et `Goal` à partir de vos lignes, et gardez les titres, les textes et les récompenses sous les identifiants |
| Garder le compteur | Additionnez, comptez ou saisissez-le dans votre propre stockage, et passez-le comme un nombre entier de 0 ou plus |
| Compter les jours | Passez `Counter::dayOf($start, $now)` |
| Conserver les déblocages | Conservez `Unlocks::toString()` à côté du but et relisez-le avec `fromString()` |
| Annoncer ou récompenser un déblocage | Envoyez chaque `MilestoneUnlocked` de `Advance::$events` à vos écouteurs |
| Laisser les administrateurs approuver | Listez `Progress::awaitingApproval()`, vérifiez le droit de la personne, puis appelez `Goal::unlock()` |
| Retirer un déblocage fait par erreur | Conservez `Unlocks::without($id)` |
| Fermer le but | Conservez `Unlocks::closed($at)` |
| Fabriquer un article sur assez de commandes | Comptez les commandes que `ProductionThreshold::counts()` accepte, et lisez `status()` |
| Rédiger les jalons et la progression | Traduisez-les dans l'application |

## Ce qui est stable

- Les valeurs de `CounterKind`, `Unlock`, `Visibility`, `RewardTerm` et `ProductionStatus`, adaptées aux colonnes de
  base de données et aux clés de traduction.
- Le texte conservé de `Unlocks` : `{"unlocked":{"<id>":<unix time>,...},"closed":<unix time>|null}`.
- L'ordre de `Goal::$milestones` : par seuil, les jalons d'un même seuil dans l'ordre donné.
- Les règles du déblocage : premiers instants gardés, rien de reverrouillé par le compteur, rien de débloqué une fois
  fermé.

## Exceptions

Chaque exception implémente `Exception\MilestonesExceptionInterface` :

- `Exception\InvalidMilestone` : un identifiant, un seuil, une valeur de compteur, un nombre de commandes ou un but hors
  de ses bornes ;
- `Exception\InvalidUnlock` : un jalon que le but ne porte pas, un déblocage sur un but fermé, plus de 200 déblocages,
  ou des déblocages conservés qui ne se relisent pas ; quand le texte n'était pas du JSON, la `JsonException` est
  l'exception précédente.
