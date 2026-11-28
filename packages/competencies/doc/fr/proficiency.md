<!-- phil-dev source-sha256=ca79d874347a48a65d329f3d074622ac4ec48cd9c67444da93f137f1e9b34bd0 -->
# Maîtrise

## Évaluations

```php
new Rating(
    competencyId: 'search',
    level: 'competent',
    ratedAt: new DateTimeImmutable('2026-11-27T10:00:00+00:00'),
    evidence: EvidenceKind::Assessment,
    sourceId: 'attempt-4821',
    raterId: null,
);
```

Une évaluation dit qu'une personne a atteint un niveau d'une compétence à un instant, et sur quoi elle repose :

| `EvidenceKind` | L'évaluation repose sur |
|---|---|
| `Assessment` | une tentative à un examen |
| `Course` | un cours terminé |
| `Manual` | le jugement d'une personne (la valeur par défaut) |
| `PriorLearning` | un acquis antérieur qu'un réviseur a accepté ; le réviseur est obligatoire |
| `External` | un enregistrement d'un autre système, tel un badge reçu |

Une évaluation ne contient que des identifiants : ni nom, ni adresse courriel, ni réponse. L'application garde les
évaluations de chaque personne et les donne au calculateur ; l'évaluation elle-même ne nomme pas la personne.

## Acquis antérieurs

```php
$claim = new PriorLearningClaim('claim-12', 'learner-7', 'search', 'competent', $submittedAt, ['file-301', 'file-302']);

$rating = $claim->accept('reviewer-3', $reviewedAt);            // at the claimed level
$rating = $claim->accept('reviewer-3', $reviewedAt, 'beginner'); // at the level the reviewer grants
```

Une demande contient les identifiants de 20 documents au plus. `accept()` refuse une révision par l'apprenant et une
révision antérieure au dépôt de la demande, et donne une évaluation d'acquis antérieur dont la source est la demande et
dont l'évaluateur est le réviseur. Une demande refusée ne donne aucune évaluation : l'application consigne le refus
comme elle l'entend.

## Le calculateur

`ProficiencyCalculator::evaluate($framework, $ratings)` donne l'état de chaque compétence pour une personne :

1. La plus récente évaluation de chaque compétence compte ; de deux évaluations au même instant, la dernière de la
   liste.
2. Une évaluation d'une compétence que le référentiel ne contient pas, ou à un niveau que son échelle ne contient pas,
   est mise de côté dans `Proficiencies::$ignored`, jamais devinée.
3. Des feuilles vers la racine, une compétence est maîtrisée quand son évaluation est à un niveau de maîtrise, ou quand
   ses enfants satisfont sa règle d'agrégation. Rendue maîtrisée par ses enfants, elle atteint le premier niveau de
   maîtrise de l'échelle, même si elle avait été évaluée plus bas.

L'arbre est lu une seule fois : le temps croît avec le nombre de compétences et d'évaluations, non avec la profondeur.
Le calculateur ne retient rien entre deux appels.

## Les résultats

`Proficiencies` donne chaque `Proficiency` dans l'ordre de l'arbre avec `all()`, les compétences maîtrisées avec
`proficient()`, une compétence avec `of()`, et `isProficient()`. Une `Proficiency` contient :

| Propriété | Ce qu'elle contient |
|---|---|
| `level` | le niveau atteint, ou null |
| `proficient` | si la compétence est maîtrisée |
| `source` | `ProficiencySource::Rated`, `Aggregated` ou `None` |
| `rating` | la plus récente évaluation de la compétence elle-même, ou null |
| `proficientChildren`, `children` | combien d'enfants sont maîtrisés, sur combien |
