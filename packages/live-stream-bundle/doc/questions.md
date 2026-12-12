# The questions of the stage

A `QuestionBoard` holds the questions of a stream's stage and the moderator's decisions. Each `Question` keeps its text
as written, on one line, and the instant it was asked.

## Similar questions

`SimilarQuestions` scores two questions by their words in any order, 0 to 100: each text in lowercase without
accents, cut into words, the words sorted and joined, then compared by their longest common subsequence. "Peut-on
enregistrer cet atelier ?" and "Cet atelier, peut-on l'enregistrer ?" score 97.

The same words in another order score 100 even when the order changes the meaning: "Qui présente Léa ?" and "Qui Léa
présente ?" ask about different people. That is why a pair is only ever proposed, never merged by itself.

## The moderator's decisions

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

The suggestions are the pairs of open questions, in different turns and not kept apart, that reach the threshold: the
closest first. An answered question joins no other turn. A board holds 1,000 questions at most.
