<!-- phil-dev source-sha256=2150c195158412288ffe9d9647a4b2c55aba8d31f704ffd3a6fc2a4a7f3742c3 -->
# Banque et tentatives

## La banque versionnée

Un `QuestionRepository` garde les versions des questions et des stimuli ; une version ajoutée ne change jamais, et un
stockage en refuse une seconde de même identifiant et de même numéro. `QuestionBank` lui ajoute :

- `save()` garde une nouvelle question comme sa version 1, et une question corrigée comme la version suivante du même
  identifiant. Une question d'un autre type est une autre question : elle est refusée. Une question qui ne diffère pas
  de la dernière version n'ajoute rien, de sorte qu'importer deux fois le même fichier ne change rien.
- `saveStimulus()` fait de même pour un stimulus.
- `exists()` dit si une question est là, quelle que soit sa version.

`InMemoryQuestionRepository` garde les versions en mémoire, pour les tests et pour une banque lue d'un document.

## Évaluations

Une `Assessment` contient de 1 à 500 questions, chacune un `AssessmentItem` avec ses points — plus de 0, 10 000 au
plus —, un `Behaviour`, une limite de temps d'une minute à un jour ou aucune, de 1 à 100 tentatives par personne ou
aucune limite, et une note de passage de 0 à sa note maximale. Une évaluation nomme ses questions par identifiant : une
tentative prend la dernière version de chacune à son démarrage.

## Tentatives

`Attempt::start()` prend la dernière version de chaque question et de son stimulus, et les garde avec les points, le
comportement, la note de passage, les essais et l'échéance : corriger ensuite la banque ou l'évaluation ne change jamais
une tentative. Une question ou un stimulus absent de la banque lance une `UnknownQuestion`.

`record()` enregistre une réponse à la question d'une position, comptée à partir de 0 : en mode différé, elle remplace
celle qui est enregistrée ; en mode interactif, c'est l'essai suivant. Elle refuse par une `AttemptRefused` dont la
`reason` dit pourquoi :

| Raison | Quand |
|---|---|
| `attempt.ended` | la tentative a pris fin |
| `attempt.expired` | l'échéance est passée, au-delà du délai de grâce |
| `attempt.no_tries_left` | les essais sont épuisés, ou un essai a obtenu tous les points |
| `attempt.unknown_item` | aucune question à la position, ou pas la version que la tentative a montrée |
| `attempt.certainty_required`, `attempt.certainty_not_used` | la certitude manque dans la notation selon la certitude, ou elle est donnée ailleurs |

`triesLeft()` dit les essais restants pour une question. Une tentative est immuable : chaque opération renvoie la
tentative modifiée.

### L'échéance

L'échéance est celle du serveur : le début plus la limite de temps plus le temps supplémentaire de la personne.
`record()` et `end()` prennent l'instant du serveur et un délai de grâce en secondes, pour les réponses envoyées par le
réseau au moment où le temps s'écoule. `secondsLeft()` donne ce qu'un écran décompte ; `isPastDeadline()` dit si
l'échéance est passée.

### Adaptations

Une `Accommodation` donne à une personne des secondes supplémentaires, jusqu'à un jour, et des essais supplémentaires
par question en mode interactif, jusqu'à dix. Elle est passée à `start()` ; la tentative en garde l'effet.

### La fin et sa raison

`end()` met fin à la tentative avec une `EndReason`, gardée avec elle :

| Raison | Signifie |
|---|---|
| `EndReason::Submitted` | la personne l'a envoyée |
| `EndReason::TimeExpired` | son temps s'est écoulé ; les réponses enregistrées avant l'échéance sont notées |
| `EndReason::AdaptiveStop` | un moteur adaptatif l'a arrêtée, sa mesure étant assez précise |

Une tentative passée son échéance prend fin à celle-ci, comme hors délai, quelle que soit la raison donnée ;
`expireIfDue()` la termine ainsi quand son échéance est passée, et la renvoie inchangée autrement.

### Notation à la main

Une fois la tentative terminée, `mark()` donne à la réponse d'une dissertation sa `ManualMark` : de 0 aux points de la
question, avec qui l'a donnée, son commentaire et le moment. Le correcteur la compte ; jusque-là, la tentative attend
une personne.
