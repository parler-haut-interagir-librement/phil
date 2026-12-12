<!-- phil-dev source-sha256=ea3cb4d48d3eae6106517df3e21ad19b69c18720bc3b9621ad2a4ecfd6ce823c -->
# Les questions de la scène

Un `QuestionBoard` tient les questions de la scène d'une diffusion et les décisions de la modératrice. Chaque
`Question` garde son texte tel qu'il a été écrit, sur une ligne, et l'instant où elle a été posée.

## Les questions semblables

`SimilarQuestions` note deux questions d'après leurs mots dans n'importe quel ordre, de 0 à 100 : chaque texte en
minuscules sans accents, découpé en mots, les mots triés et joints, puis comparés par leur plus longue sous-suite
commune. « Peut-on enregistrer cet atelier ? » et « Cet atelier, peut-on l'enregistrer ? » obtiennent 97.

Les mêmes mots dans un autre ordre obtiennent 100 même quand l'ordre change le sens : « Qui présente Léa ? » et « Qui
Léa présente ? » parlent de personnes différentes. C'est pourquoi une paire est seulement proposée, jamais fusionnée
d'elle-même.

## Les décisions de la modératrice

```php
$board->ask(new Question('q1', 'Peut-on enregistrer cet atelier ?', $now));

foreach ($board->suggestions($similarQuestions) as $pair) {
    // $pair->first->text and $pair->second->text, side by side, with $pair->score
}

$board->answerTogether('q1', 'q3'); // one turn for both
$board->keepApart('q2', 'q4');      // two turns; the pair is not proposed again
$board->markAnswered('q1');         // the whole turn
$board->openTurns();                // the turns still to answer, in the order they reached the board
```

Les suggestions sont les paires de questions ouvertes, dans des tours différents et non gardées séparées, qui
atteignent le seuil : les plus proches d'abord. Une question répondue ne rejoint aucun autre tour. Un tableau tient au
plus 1 000 questions.
