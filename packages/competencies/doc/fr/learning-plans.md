<!-- phil-dev source-sha256=da3ce41d575c6cdffb32df95ab6c19f271510d936ab7536fdca6a8b4df7480c4 -->
# Plans d'apprentissage

Un plan vise, pour une personne, des compétences, chacune à un niveau. Le niveau qu'une personne détient et le niveau
qu'un plan demande sont distincts : un rôle peut demander `expert` là où `competent` est déjà maîtrisé.

## Gabarits et plans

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

Un gabarit et un plan visent de 1 à 500 compétences, chacune une seule fois. Un plan fait à partir d'un gabarit copie
ses cibles et se souvient du gabarit ; il peut ensuite différer. Les plans sont des valeurs : `withTarget()`,
`withoutTarget()` et `withDueAt()` donnent un autre plan, et la dernière cible n'est jamais retirée.

## Vérifier et évaluer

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

`check()` refuse, avec `InvalidPlan`, un plan qui lit un autre référentiel, une cible sur une compétence que le
référentiel ne contient pas et un niveau que son échelle ne contient pas. `evaluate()` vérifie le plan, et refuse des
maîtrises évaluées sur un autre référentiel.

Une cible sans niveau est atteinte par une compétence maîtrisée, par une évaluation ou par ses enfants. Une cible avec un
niveau est atteinte par ce niveau ou un niveau plus haut. Chaque `TargetProgress` contient la cible, le niveau demandé —
le premier niveau de maîtrise de l'échelle pour une cible sans niveau —, le niveau atteint et l'indication que la cible
est atteinte.
