<!-- phil-dev source-sha256=52ca7d6c753fccc54ae7dcfc0c638801a6f5bd2990d1a52bdbadf50f107c60bb -->
# Points d'extension

Le bundle est dans ses versions `0.x` : ses services, ses contrats et ses gabarits peuvent changer dans une version
mineure, ce que dit le journal des modifications. Ils sont destinés à être stables à partir de la `1.0`.

| Pour | Faites |
|---|---|
| Nommer la personne autrement que par l'utilisateur de Symfony Security | Implémentez `Application\Contract\CurrentPerson` et nommez le service dans `phil_assessment.person` |
| Stocker la banque, les évaluations ou les tentatives ailleurs | Créez un alias de `Domain\Repository\QuestionBankRepository`, `AssessmentRepository` ou `AttemptRepository` vers le service de l'application |
| Donner un autre aspect aux écrans | Remplacez les gabarits dans `templates/bundles/PhilAssessmentBundle/` |
| Utiliser les services sans les pages | Mettez `pages` à `false` et appelez `Attempts`, `Marking`, `BankAdministration` et `AttemptPresenter` |
| Décider qui passe, note ou gère | Réglez les rôles, ou ajoutez un voter de l'application sur les attributs du bundle |
| Importer des questions d'ailleurs | Appelez `BankAdministration::importDocument()` avec un document du format d'échange |

## Les dépôts

Un `AttemptRepository` écrit une tentative sur la révision lue et dit quand une autre écriture est passée la première,
et refuse une nouvelle tentative dont la personne a déjà le numéro à l'évaluation ; un `QuestionBankRepository` refuse
une version qui existe. Une implémentation tient ces promesses, sur lesquelles le bundle compte pour ne jamais perdre une
réponse ni une correction, ni donner à une personne plus de tentatives que permis.

## Les gabarits

Les gabarits reçoivent un `AttemptView` et ses `ItemView`, qui ne contiennent les réponses attendues et la rétroaction
d'une question qu'une fois sa réponse définitive. Un gabarit qui en remplace un garde le champ CSRF `_token`, les
contrôles nommés `answers[position]` et `certainty[position]`, le champ caché `shown[]` avec la position de chaque
question, les valeurs de boutons `save`, `submit` et
`check:position`, et les cibles du contrôleur de la minuterie.

## Les attributs du voter

| Attribut | Sujet |
|---|---|
| `phil_assessment.take` | une `Assessment` |
| `phil_assessment.answer` | une `Attempt` |
| `phil_assessment.view_results` | une `Attempt` |
| `phil_assessment.grade` | une `Assessment`, ou rien |
| `phil_assessment.manage` | rien |
