# Proficiency

## Ratings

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

A rating says that a person reached a level on a competency at an instant, and what it rests on:

| `EvidenceKind` | The rating rests on |
|---|---|
| `Assessment` | an attempt at an assessment |
| `Course` | a course completed |
| `Manual` | the judgement of a person (the default) |
| `PriorLearning` | prior learning a reviewer accepted; the reviewer is required |
| `External` | a record of another system, such as a badge received |

A rating holds identifiers only: no name, no email address, no answer. The application keeps the ratings of each
person and gives them to the calculator; the rating itself does not name the person.

## Prior learning

```php
$claim = new PriorLearningClaim('claim-12', 'learner-7', 'search', 'competent', $submittedAt, ['file-301', 'file-302']);

$rating = $claim->accept('reviewer-3', $reviewedAt);            // at the claimed level
$rating = $claim->accept('reviewer-3', $reviewedAt, 'beginner'); // at the level the reviewer grants
```

A claim holds the identifiers of at most 20 documents. `accept()` refuses a review by the learner and a review before
the claim was submitted, and gives a rating of prior learning whose source is the claim and whose rater is the
reviewer. A refused claim gives no rating: the application records the refusal as it sees fit.

## The calculator

`ProficiencyCalculator::evaluate($framework, $ratings)` gives the state of every competency for one person:

1. The latest rating of each competency counts; of two ratings at the same instant, the later in the list.
2. A rating of a competency the framework does not hold, or at a level its scale does not hold, is set aside in
   `Proficiencies::$ignored`, never guessed.
3. From the leaves up, a competency is proficient when its rating is at a proficient level, or when its children meet
   its aggregation rule. Made proficient by its children, it reaches the scale's first proficient level, even when it
   was rated lower.

The tree is read once: the time grows with the number of competencies and ratings, not with the depth. The calculator
keeps nothing between two calls.

## The results

`Proficiencies` gives each `Proficiency` in the order of the tree with `all()`, the proficient ones with
`proficient()`, one with `of()`, and `isProficient()`. A `Proficiency` holds:

| Property | What it holds |
|---|---|
| `level` | the level reached, or null |
| `proficient` | whether the competency is proficient |
| `source` | `ProficiencySource::Rated`, `Aggregated` or `None` |
| `rating` | the latest rating of the competency itself, or null |
| `proficientChildren`, `children` | how many children are proficient, out of how many |
