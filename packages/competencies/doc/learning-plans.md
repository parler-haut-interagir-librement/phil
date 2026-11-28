# Learning plans

A plan aims a person at competencies, each at a level. The level a person holds and the level a plan asks for are
distinct: a role may ask for `expert` where `competent` is already proficient.

## Templates and plans

```php
use Phil\Competencies\Plan\LearningPlan;
use Phil\Competencies\Plan\LearningPlanTemplate;
use Phil\Competencies\Plan\Target;

$template = new LearningPlanTemplate('new-nurse', 'New nurse', 'first-aid', [
    new Target('assess'),                 // proficiency, whatever the level
    new Target('cpr', 'expert'),          // this level or a higher one
]);

$plan = LearningPlan::fromTemplate($template, 'plan-88', 'learner-7', new DateTimeImmutable('2027-03-31T00:00:00+00:00'))
    ->withTarget(new Target('cpr', 'competent'))  // replaces the target on the same competency
    ->withoutTarget('assess');
```

A template and a plan aim at 1 to 500 competencies, each once. A plan made from a template copies its targets and
remembers the template; it may then differ. Plans are values: `withTarget()`, `withoutTarget()` and `withDueAt()` give
another plan, and the last target is never removed.

## Checking and evaluating

```php
use Phil\Competencies\Plan\PlanEvaluator;

$evaluator = new PlanEvaluator();
$evaluator->check($template, $framework);   // before the template is kept

$progress = $evaluator->evaluate($plan, $framework, $proficiencies);

$progress->met();                 // how many targets are met
$progress->total();
$progress->isComplete();
$progress->remaining();           // the targets not met yet, in the plan's order
$progress->isOverdue($now);       // due before $now and not complete
```

`check()` refuses, with `InvalidPlan`, a plan that reads another framework, a target on a competency the framework
does not hold and a level its scale does not hold. `evaluate()` checks the plan, and refuses proficiencies evaluated
against another framework.

A target without a level is met by a proficient competency, proficient by a rating or by its children. A target with
a level is met by that level or a higher one. Each `TargetProgress` holds the target, the level asked for — the scale's
first proficient level for a target without one —, the level reached and whether the target is met.
