<!-- phil-dev source-sha256=eb9ae8bcb93be4ae2429b1a4edaa70e4f298b839ff4c37b1fe523696cf65444d -->
# phil/assessment

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/assessment/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/assessment)

**Faire passer des questionnaires et des examens : types de questions, rétroaction immédiate ou différée, notation selon
la certitude, banque de questions versionnée et accommodements par personne.**

phil/assessment est une bibliothèque PHP. Elle contient les **questions** de neuf types — un choix ou plusieurs, vrai
ou faux, une réponse courte comparée à des motifs acceptés, un nombre dans une tolérance, l'appariement, l'ordre, un
texte à trous et une dissertation notée à la main —, le **stimulus** que plusieurs questions partagent, et les
**évaluations** bâties sur elles, avec leur comportement, leur limite de temps, leurs tentatives et leur note de
passage.

Une question est notée de la même façon chaque fois, et **expliquée** pas à pas : une part de ses points que chaque
type déclare — tout ou rien, par partie, bonnes moins mauvaises —, jamais un nombre à virgule flottante, chaque produit
arrondi une seule fois au millionième. Une évaluation note en **différé**, toutes les réponses à la fin, avec la
**notation selon la certitude** si on la demande, ou en mode **interactif**, chaque réponse vérifiée quand elle est
envoyée, une mauvaise réponse pouvant être retentée moyennant une pénalité.

La **banque est versionnée** : une question corrigée devient la version suivante de la même question, et une
**tentative** garde les versions qu'elle a montrées, son comportement et son échéance avec l'**adaptation** de la
personne — temps supplémentaire, essais supplémentaires. Elle enregistre les réponses jusqu'à sa fin et garde pourquoi
elle a pris fin : envoyée, hors délai ou arrêtée par un moteur adaptatif. L'écran reçoit ce qu'une question montre,
**jamais ses réponses attendues** avant que la réponse soit définitive. La **facilité et la discrimination** de chaque
question se lisent dans les tentatives notées.

Les questions, les stimuli et les évaluations circulent dans le format JSON `phil-assessment/1`, lu dans des limites et
réécrit à l'identique. Les questions viennent aussi d'un **fichier CSV** par phil/import-wizard, avec une simulation qui
refuse chaque ligne que la banque refuserait, cellule par cellule, et un fichier des lignes refusées à corriger. QTI 3.0
sert de liste de contrôle du vocabulaire, pas de format : un adaptateur peut le lire et l'écrire par-dessus la
bibliothèque.

## État

| Partie | État |
|---|---|
| Les neuf types de questions, le crédit partiel déclaré par type, les notes expliquées | Implémenté et testé |
| Questions d'ordre notées par enchaînements, réponses numériques en unités équivalentes | Implémenté et testé |
| `Decimal` et `Fraction` : points, tolérances, pénalités et parts exacts | Implémenté et testé |
| La banque versionnée, les stimuli partagés | Implémenté et testé |
| Évaluations, comportements, notation selon la certitude, adaptations | Implémenté et testé |
| Tentatives : l'échéance du serveur, essais, raisons de fin, notes données à la main | Implémenté et testé |
| `Grader`, `ItemStatistics`, `DistractorAnalysis` : notes, facilité, discrimination et choix de chaque groupe | Implémenté et testé |
| `MarkerAgreement` : l'accord exact de deux correctrices sur les mêmes copies | Implémenté et testé |
| Le format `phil-assessment/1` et la tentative stockée | Implémenté et testé |
| L'import CSV des questions par phil/import-wizard | Implémenté et testé |
| Un adaptateur QTI 3.0, la sélection adaptative, les variantes aléatoires d'une question calculée | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation et une première tentative du début à la fin. |
| [Questions](doc/fr/questions.md) | Les neuf types, leurs réponses, leur crédit partiel, les stimuli et ce qu'un écran montre. |
| [Notation](doc/fr/marking.md) | Les décimaux et les parts, l'explication, les comportements, la notation selon la certitude, les statistiques. |
| [Banque et tentatives](doc/fr/bank-and-attempts.md) | Les versions, les tentatives, l'échéance, les adaptations, les raisons de fin, la notation à la main. |
| [Format d'échange](doc/fr/exchange-format.md) | Le format JSON `phil-assessment/1`, ses limites et la tentative stockée. |
| [Import CSV](doc/fr/csv-import.md) | Le fichier CSV des questions, ses cellules, la simulation et les lignes refusées. |
| [Points d'extension](doc/fr/extension-points.md) | Le dépôt, les interactions, et ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, les cibles de fuzzing et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/assessment
```

```php
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Bank\QuestionBank;
use Phil\Assessment\Format\AssessmentDocument;
use Phil\Assessment\Grading\Grader;

$document = AssessmentDocument::fromJson($json);
$repository = new InMemoryQuestionRepository();
$bank = new QuestionBank($repository);

foreach ($document->questions as $question) {
    $bank->save($question);
}

$assessment = $document->assessments[0];
$attempt = Attempt::start($attemptId, $assessment, $repository, $personId, null, $now);
$question = $repository->find($attempt->items[0]->question, $attempt->items[0]->version);
$attempt = $attempt->record(0, $question, $question->interaction->answer($_POST['answer']), $now);
$result = new Grader($repository)->grade($attempt->end(EndReason::Submitted, $now));
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-mbstring`, et phil/import-wizard pour l'import CSV.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
