# Installation

```sh
composer require phil/competencies
```

The package needs PHP 8.5 or later and `ext-mbstring`. It requires `phil/import-wizard`, which reads CSV files within
their bounds, and `phil/url`, which reads the URLs of competencies as a browser does.

## A first framework

```php
use Phil\Competencies\AggregationRule;
use Phil\Competencies\Competency;
use Phil\Competencies\Framework;
use Phil\Competencies\ProficiencyCalculator;
use Phil\Competencies\Rating;
use Phil\Competencies\Scale;
use Phil\Competencies\ScaleLevel;

$scale = new Scale('four-levels', [
    new ScaleLevel('novice', 'Novice'),
    new ScaleLevel('beginner', 'Beginner'),
    new ScaleLevel('competent', 'Competent', proficient: true),
    new ScaleLevel('expert', 'Expert', proficient: true),
]);

$framework = new Framework('first-aid', 'First aid', $scale, [
    new Competency('assess', 'Assess the scene', code: '1'),
    new Competency('cpr', 'Give CPR', code: '2', rule: AggregationRule::all()),
    new Competency('cpr-adult', 'CPR on an adult', 'cpr', '2.1'),
    new Competency('cpr-child', 'CPR on a child', 'cpr', '2.2'),
]);

$proficiencies = new ProficiencyCalculator()->evaluate($framework, [
    new Rating('cpr-adult', 'competent', new DateTimeImmutable('2026-11-20T10:00:00+00:00')),
    new Rating('cpr-child', 'expert', new DateTimeImmutable('2026-11-21T10:00:00+00:00')),
]);

$proficiencies->of('cpr')->proficient;   // true: both children are proficient
$proficiencies->of('cpr')->level;        // 'competent', the scale's first proficient level
```

An application stores its frameworks and the ratings of each person as it sees fit, and rebuilds the values to
evaluate them: see [extension points](extension-points.md).
