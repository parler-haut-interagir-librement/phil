# Installation

```sh
composer require phil/story-graph
```

The package needs PHP 8.5 or later and `phil/rules`, which reads the conditions of choices. It has no other
dependency, no configuration and no service to register: its classes are built with `new`, and each keeps no state
between calls, so one instance serves every request of a long-running worker.

## A first story

A story is built in code, or read from its JSON form or from Twee.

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

The constructor checks the whole story and throws `Exception\InvalidStory` on the first fault, or
`Exception\LimitExceeded` past a bound. Then check its shape with `Check\GraphChecker` before publishing it, and move
readers through it with `Navigator`: see [Stories and readings](stories.md).
