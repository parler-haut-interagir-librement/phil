<!-- phil-dev source-sha256=aa872ed18ed02047a9016cff97275bd585ccbffad7667932fcbf6ae43dd4daba -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les remises, les répartitions, les évaluations et les tentatives dans votre stockage | Implémentez `Contract\PeerReviewStore` et passez-le à `PeerReview` |
| Réagir à ce que font les participants — aviser un correcteur, décerner un insigne, journaliser | Passez un répartiteur d'événements PSR-14 et écoutez les événements de `Event\` |
| Lire les phases sur une autre heure | Passez n'importe quelle horloge PSR-20 |
| Noter à partir de vos propres données, ou hors ligne | Appelez `Grading\Grader::grade()` avec les remises, les répartitions, les évaluations et les statuts d'étalonnage |
| Répartir sans le service | Appelez `Allocator::allocate()`, puis enregistrez vous-même les répartitions |

## Le stockage

`PeerReviewStore` limite chaque lecture à une seule activité. Une implémentation :

- remplace une remise par son identifiant, une évaluation par sa remise et son correcteur, et garde une répartition une
  seule fois par remise et par correcteur ;
- liste les remises par identifiant, les répartitions et les évaluations par remise puis par correcteur, et les
  tentatives dans l'ordre où elles ont été faites ;
- ne garde entre deux requêtes que ce qu'elle stocke, pour que `PeerReview` reste sûr dans un *worker* de longue durée.

`Memory\InMemoryPeerReviewStore` est l'implémentation de référence, pour les tests et l'usage dans un seul processus.

## Les événements

| Événement | Quand | Porte |
|---|---|---|
| `SubmissionReceived` | Un travail est remis, ou remis de nouveau | Activité, remise, auteur |
| `ReviewersAllocated` | Des correcteurs sont répartis, au hasard ou à la main | Activité, les correcteurs une seule fois chacun, le nombre |
| `CalibrationAttempted` | Un exemple est tenté | Activité, exemple, correcteur, accord ou non |
| `AssessmentSubmitted` | Une évaluation est enregistrée, ou remplacée | Activité, remise, correcteur, genre |

Les événements ne portent que des identifiants ; un écouteur qui a besoin de plus lit le stockage. Ce sont de simples
objets, prêts pour un transport asynchrone.

## Exceptions

Chaque exception implémente `Exception\PeerReviewException` : `InvalidInput` pour une valeur jamais acceptée, `Refused`
pour une demande valide que l'activité refuse maintenant, `NotFound` pour une remise ou un exemple que l'activité n'a
pas.
