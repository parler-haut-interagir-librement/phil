<!-- phil-dev source-sha256=9994bb15a27ae0df5781c412d663d245b88abb1ee7dbc7cd8d29d2cae17128df -->
# Format d'échange

## `phil-assessment/1`

`AssessmentDocument` écrit et lit les stimuli, les questions et les évaluations comme un seul document JSON. Un document
relu s'écrit de la même façon.

```json
{
    "format": "phil-assessment/1",
    "stimuli": [
        {"id": "passage", "version": 1, "title": "The solar system", "text": "The planets go round the Sun."}
    ],
    "questions": [
        {"id": "capital", "version": 1, "type": "single_choice", "stem": "Which city is the capital of France?",
         "feedback": "Paris has been the capital since 987.", "tags": ["geography"],
         "choices": [{"id": "paris", "text": "Paris"}, {"id": "lyon", "text": "Lyon"}], "correct": ["paris"],
         "partial_credit": "all_or_nothing"},
        {"id": "order", "version": 1, "type": "ordering", "stem": "Put the planets in order.", "stimulus": "passage",
         "items": [{"id": "mercury", "text": "Mercury"}, {"id": "venus", "text": "Venus"}], "partial_credit": "per_part"}
    ],
    "assessments": [
        {"id": "quiz", "title": "General knowledge", "items": [{"question": "capital", "points": "2"}],
         "behaviour": {"mode": "interactive", "max_tries": 3, "penalty": "0.25"},
         "time_limit": 600, "max_attempts": 3, "pass_mark": "1"}
    ]
}
```

Les décimaux sont des chaînes, comme `"1.5"`. Les champs omis prennent leur valeur par défaut : version 1, aucune
rétroaction, aucun stimulus, aucune étiquette, le premier crédit partiel du type, une tolérance de 0, une réponse
courte de 200 caractères et une dissertation de 10 000, trois essais sans pénalité, aucune limite de temps, aucune
limite de tentatives, aucune note de passage.

## Les champs de chaque type

| Type | Champs |
|---|---|
| `single_choice`, `multiple_choice` | `choices` (`id`, `text`), `correct` (identifiants), `partial_credit`, `draw` (un choix unique : combien de choix une tentative montre) |
| `true_false` | `correct` (`true` ou `false`) |
| `short_answer` | `patterns` (`pattern`, `percent`), `case_sensitive`, `max_length`, `partial_credit` |
| `numeric` | `expected`, `tolerance`, `unit` (un symbole de `Unit`), `equivalent_units` (`true` pour convertir une réponse dans une autre unité de la même grandeur) |
| `matching` | `premises`, `targets` (`id`, `text`), `pairs` (la cible de chaque prémisse), `partial_credit` |
| `ordering` | `items` (`id`, `text`) dans le bon ordre, `partial_credit` (`all_or_nothing`, `per_part` ou `transitions`) |
| `cloze` | `text` avec des trous `[[id]]`, `gaps` (`accepted`, `case_sensitive`) par identifiant, `partial_credit` |
| `essay` | `max_length`, `guidance` |

Le `behaviour` d'une évaluation est `{"mode": "deferred", "certainty": false}` ou
`{"mode": "interactive", "max_tries": 3, "penalty": "0"}`.

## Limites

La lecture est bornée avant que quoi que ce soit soit construit : 4 Mio, une profondeur de 32, 5 000 stimuli, 5 000
questions et 200 évaluations. Chaque champ est vérifié ; un champ manquant, de mauvaise forme ou qui enfreint une règle
lance une `InvalidDocument` dont le message nomme son chemin — `document.questions[3].correct` —, jamais sa valeur.

`QuestionFormat` et `AssessmentFormat` lisent et écrivent une question, un stimulus, une évaluation ou une adaptation,
pour un stockage qui les garde un à un.

## La tentative stockée

`AttemptFormat` écrit une tentative comme les champs qu'un stockage garde, sous le format `phil-assessment-attempt/1`,
ses instants en UTC à la seconde : les versions qu'elle a montrées, le comportement, les essais permis, l'échéance,
chaque essai avec sa réponse, sa certitude et son instant, les notes données à la main, la fin et sa raison. Elle les
relit à l'identique, et lance une `InvalidDocument` sur une tentative stockée qu'elle ne peut pas lire.
