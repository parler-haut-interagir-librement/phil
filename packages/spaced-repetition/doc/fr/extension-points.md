<!-- phil-dev source-sha256=769c812c7ccc7ece56509afcff144349c6e7af4c9368c1283307133289138925 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Régler le calendrier — poids, rétention, intervalle maximal, étapes, dispersion, révisions du même jour | Passez `Parameters` à `Scheduler` |
| Utiliser des poids optimisés pour un apprenant ou un cours | Passez-les en premier argument de `Parameters` |
| Disperser les intervalles à partir d'une autre source | Implémentez `Fuzz\FuzzSourceInterface` et passez-la à `Scheduler` ; gardez-la sans état pour que les rejeux redonnent les mêmes cartes |
| Désactiver la dispersion | `new Parameters(enableFuzz: false)` |
| Ordonner une séance autrement | Lisez `Scheduler::retrievability()` et ordonnez les cartes dans l'application ; `ReviewQueue` est un ordre parmi d'autres |
| Stocker les cartes et les journaux | Associez les propriétés publiques à des colonnes, ou utilisez `JsonCodec` |

## Ce qui est stable

- Les valeurs de `Rating` (1 à 4, celles de l'algorithme publié et de tous les optimiseurs) et de `CardState`, qui
  conviennent à une colonne de base de données.
- La forme JSON de la version 1 de `JsonCodec` : une forme ultérieure prend une autre version, et le codec dit
  laquelle il lit.
- Les poids par défaut, jusqu'à ce qu'une version dise le contraire dans son CHANGELOG : les changer replanifie toutes
  les cartes qui les utilisent.

## Exceptions

Toute exception implémente `Exception\SpacedRepetitionExceptionInterface` :

- `Exception\InvalidInput` : une carte, un journal ou des paramètres hors de leurs bornes, plus de cartes ou de
  journaux dans un appel que ce qui est permis, les journaux d'une autre carte ou dans le désordre dans un rejeu ;
- `Exception\InvalidEncoding` : une carte ou un journal stockés que le codec refuse.
