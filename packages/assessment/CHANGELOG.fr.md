<!-- phil-dev source-sha256=1129243b4f85d5d22ddf0fc1293c26a88849a536c1665aac0040a20a740d4598 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/assessment` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Sécurité

- Exige `phil/import-wizard` 0.3.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-12-22

### Corrigé

- La limite de temps d'une tentative et son délai de grâce durent le temps prévu autour d'un changement d'heure, quand
  l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PartialCredit::Transitions`, pour une question d'ordre : une part par paire d'éléments consécutifs qui se suivent
  comme dans le bon ordre, sur un de moins que le nombre d'éléments, avec l'étape `ordering.transitions` et les
  positions des paires gardées.
- `Unit` et `Dimension` : une question numérique peut nommer l'unité de son nombre attendu et admettre les unités
  équivalentes ; une réponse dans une autre unité de la même grandeur est convertie exactement avant d'être comparée
  (`numeric.converted`), une réponse dans une unité d'une autre grandeur n'obtient rien (`numeric.dimension`), comme une
  réponse dans une unité que la question n'admet pas (`numeric.unit_refused`) ; une unité inconnue est refusée avec
  `answer.unknown_unit`. Champs `unit` et `equivalent_units` dans le format d'échange.
- `MarkerAgreement` et `Disagreement` : l'accord exact de deux correctrices sur les copies notées par les deux, les
  désaccords à relire et, à part, les copies qui attendent leur seconde note.
- `Attempt::seedFor()` : la graine d'une question dans une tentative.
- L'import CSV lit `draw`, `unit` et `equivalent_units`.
- `Question`, `Stimulus`, `QuestionType`, `PartialCredit`, `Choice` et `Answer` : une version d'une question avec son
  énoncé, son interaction, sa rétroaction, son stimulus partagé et jusqu'à 20 étiquettes, des identifiants de 64
  caractères au plus et des textes bornés.
- Les neuf interactions, le vocabulaire de QTI 3.0 servant de liste de contrôle : un choix ou plusieurs parmi 2 à 50,
  vrai ou faux, une réponse courte comparée à 1 à 20 motifs avec `*` et leur pourcentage, un nombre décimal dans une
  tolérance, 2 à 30 prémisses appariées à des cibles, 2 à 30 éléments mis en ordre, un texte de 1 à 30 trous, et une
  dissertation notée à la main. Chacune lit une réponse ou la refuse avec un code court, la note de façon déterministe
  avec les étapes qui expliquent la note, et montre les options sans les réponses attendues, les cibles et les éléments
  dans l'ordre du germe de la tentative et jamais dans le bon ordre.
- Un choix unique qui tire ses choix : `draw` choix par tentative, le bon et des mauvais tirés par le germe de la
  tentative, dans l'ordre de l'autrice ; `answerShown()` refuse un choix que la tentative n'a pas montré, et
  `drawShortfall()` signale une réserve plus petite que le tirage.
- Le crédit partiel déclaré par type : tout ou rien, par partie, bonnes moins mauvaises.
- `Decimal` et `Fraction` : points, tolérances, pénalités et parts exacts, jamais des nombres à virgule flottante,
  chaque note arrondie une seule fois, la moitié loin de zéro, au millionième.
- `Behaviour`, `Certainty`, `Assessment`, `AssessmentItem` et `Accommodation` : notation différée ou interactive, 1 à 10
  essais moyennant une pénalité, notation selon la certitude à 1, 2 ou 3 fois les points et à 0, −2 ou −6 fois ceux-ci,
  1 à 500 questions, une limite de temps, des tentatives et une note de passage ; le temps supplémentaire et les essais
  supplémentaires d'une personne.
- `QuestionRepository`, `InMemoryQuestionRepository` et `QuestionBank` : la banque versionnée, une question corrigée
  devenant la version suivante de la même question, une question d'un autre type refusée, une question qui ne diffère
  pas n'ajoutant rien.
- `Attempt` : les versions des questions et des stimuli, le comportement, la note de passage, les essais et l'échéance
  gardés au départ ; les réponses enregistrées jusqu'à la fin, refusées après l'échéance du serveur et son délai de
  grâce ; la fin et sa raison gardées — envoyée, temps écoulé, arrêt adaptatif — ; les dissertations notées à la main
  une fois la tentative terminée.
- `Grader`, `AttemptResult` et `ItemResult` : les notes expliquées pas à pas, le total, le total le plus élevé, les
  réponses qui attendent une personne et la réussite.
- `ItemStatistics` et `QuestionStatistics` : la facilité et la discrimination de chaque version d'une question, en
  lecture seule, et les questions qui distinguent trop peu.
- `DistractorAnalysis`, `DistractorTable` et `ChoiceCount` : pour chaque question à choix ou de type vrai ou faux, les
  choix des 27 % forts et des 27 % faibles, classés sans la note de cette question, le premier essai d'une tentative
  interactive, et les mauvais choix qui attirent plus le groupe fort.
- `AssessmentDocument`, `QuestionFormat`, `AssessmentFormat` et `AttemptFormat` : le format d'échange
  `phil-assessment/1` et la tentative stockée, lus dans 4 Mio et une profondeur de 32 avec le chemin de chaque faute,
  réécrits à l'identique.
- `QuestionImportProfile`, `QuestionRowRule` et `QuestionImportTarget` : le fichier CSV de questions par
  phil/import-wizard, chaque ligne que la banque refuserait refusée dans la simulation avec sa cellule, les lignes
  importées enregistrées comme nouvelles versions ; `QuestionImportProfile::limits()`, un fichier de 1 Mio, 500 lignes
  et 32 cellules au plus, pour que la mémoire prise par la lecture d'un fichier reste bornée.
- Les cibles de fuzzing du format d'échange et du fichier CSV de questions, et le banc d'essai de la notation, de la
  lecture et des statistiques.
- La documentation dans `doc/` : installation, questions, notation, banque et tentatives, format d'échange, import CSV,
  points d'extension, tests et référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Le tirage d'un choix unique et l'ordre des éléments et des cibles suivent l'identifiant de la tentative avec celui
  de la question, de sorte que deux questions dont les choix partagent des identifiants ne sont ni tirées ni ordonnées
  pareil. Une tentative commencée avant garde ses réponses, mais peut montrer d'autres choix.
- `DistractorAnalysis` ne compte un choix laissé hors du tirage d'une tentative que parmi les tentatives qui l'ont vu :
  `ChoiceCount::$upperShown` et `$lowerShown`, et `deservesReview()` compare les parts de chaque groupe.
