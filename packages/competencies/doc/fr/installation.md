<!-- phil-dev source-sha256=780086bce8d952b02feeba9a85697d0f1b8615cc0fcd3a38bf85088e10efce34 -->
# Installation

```sh
composer require phil/competencies
```

Le paquet exige PHP 8.5 ou une version plus récente et `ext-mbstring`. Il requiert `phil/import-wizard`, qui lit les
fichiers CSV dans leurs bornes, et `phil/url`, qui lit les adresses des compétences comme le fait un navigateur.

## Un premier référentiel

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

Une application stocke ses référentiels et les évaluations de chaque personne comme elle l'entend, et reconstruit les
valeurs pour les évaluer : voyez les [points d'extension](extension-points.md).
