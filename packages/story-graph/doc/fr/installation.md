<!-- phil-dev source-sha256=638700212e4b13eceb6c8d2d9903a7896bd22786d7d1b62f5a65fc4df85daaf9 -->
# Installation

```sh
composer require phil/story-graph
```

Le paquet exige PHP 8.5 ou une version plus récente, et `phil/rules`, qui lit les conditions des choix. Il n'a aucune
autre dépendance, aucune configuration et aucun service à enregistrer : ses classes se construisent avec `new`, et
chacune ne garde aucun état entre les appels, de sorte qu'une seule instance sert toutes les requêtes d'un *worker* de
longue durée.

## Une première histoire

Une histoire se construit en code, ou se lit depuis sa forme JSON ou depuis Twee.

```php
use Phil\Rules\Json\RuleReader;
use Phil\Rules\Type\ConditionTypes;
use Phil\StoryGraph\Choice;
use Phil\StoryGraph\Effect;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Story;
use Phil\StoryGraph\WhenLocked;

$rules = new RuleReader(ConditionTypes::builtIn());
$hasRead = $rules->fromJson('{"version": 1, "condition":
    {"type": "fact.equals", "operands": {"fact": "var.readCase", "value": true}}}');

$story = new Story(
    'lesson-3',
    'Intro',
    [
        new Node('Intro', body: 'A customer calls…', choices: [
            new Choice('read', 'Read the case', 'Case', effects: [Effect::set('readCase', true)]),
            new Choice('decide', 'Decide now', 'Decision', $hasRead, whenLocked: WhenLocked::Show),
        ]),
        new Node('Case', body: 'The file says…', choices: [new Choice('decide', 'Decide', 'Decision')]),
        new Node('Decision', body: 'What do you do?', choices: [
            new Choice('refund', 'Refund', 'Good'),
            new Choice('refuse', 'Refuse', 'Poor'),
        ]),
        new Node('Good', NodeKind::Ending, 'The customer stays.', outcome: 'passed'),
        new Node('Poor', NodeKind::Ending, 'The customer leaves.', outcome: 'failed'),
    ],
    ['readCase' => false],
    'Handling a complaint',
);
```

Le constructeur vérifie toute l'histoire et lève `Exception\InvalidStory` à la première faute, ou
`Exception\LimitExceeded` au-delà d'une borne. Vérifiez ensuite sa forme avec `Check\GraphChecker` avant de la
publier, et faites parcourir l'histoire aux lecteurs avec `Navigator` : voir [Histoires et lectures](stories.md).
