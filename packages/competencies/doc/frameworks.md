# Frameworks

A `Framework` holds a tree of `Competency` values, the `Association` values between them and the `Scale` they are rated
on. It is a value: a new version of a framework is another `Framework` with the same identifier, and its competencies
keep their identifiers, so that ratings and plans made against an earlier version still name them.

## Competencies and the tree

```php
new Competency(
    id: 'search',                         // stable identifier: 255 bytes at most, no control character
    name: 'Search for information',       // 4 000 bytes at most
    parentId: 'info',                     // null for a root
    code: '1.2',                          // what people read, 64 bytes at most
    description: 'Uses search engines…',  // 20 000 bytes at most
    uri: Url::fromString('https://frameworks.example/c/search'),
    rule: AggregationRule::atLeast(2),    // all children by default
);
```

The competencies are given in any order: a child may come before its parent. Siblings keep the order they are given
in. The framework reads them parents first: `competencies()` gives each root followed by its descendants, `roots()`,
`children()`, `parent()`, `ancestors()` and `depth()` walk the tree, and `get()` and `has()` find a competency by its
identifier. A competency the framework does not hold is refused with `UnknownCompetency`.

A framework holds at most 10 000 competencies, 32 levels deep. `InvalidFramework` refuses a competency given twice, a
parent that is not in the framework, a competency that is its own ancestor, a tree deeper than 32 levels, and an empty
identifier or title.

## Associations

```php
new Association('browse', AssociationType::Precedes, 'search');
```

An association links an origin to a destination beside the tree, with the names CASE gives these links: `isRelatedTo`,
`precedes`, `isPeerOf`, `isPartOf`, `exactMatchOf` and `replacedBy`. Both ends are competencies of the framework, never
the same one, and an association is given once. `associationsOf($id)` gives the associations of a competency, as their
origin or their destination, of one type or of all. A framework holds at most 50 000 associations.

## Scales

A `Scale` holds from 2 to 20 `ScaleLevel` values, from the lowest to the highest, each with a code, a name and whether
it is proficient. The proficient levels are the highest ones: a level that is not proficient above a proficient one is
refused, and a scale has at least one proficient level. `Scale::binary()` gives `not-yet` and `proficient`.

`rankOf()` gives the position of a level, `reaches($level, $required)` whether a level is the required one or higher,
and `firstProficient()` the lowest proficient level.

## Aggregation rules

| Rule | Written | A competency with children is proficient when |
|---|---|---|
| `AggregationRule::all()` | `all` | every child is proficient (the default) |
| `AggregationRule::atLeast(2)` | `at-least:2` | at least that many children are proficient |
| `AggregationRule::manual()` | `manual` | never by its children: only a rating of it counts |

A competency without children is proficient only by a rating of it, whatever its rule. A rule `at-least:N` with fewer
than N children is refused when the framework is built: it could never be met.

## Origin

`Origin::Local` marks a framework written in the application, `Origin::Case` one read from a CASE package; the Open
Badges alignments tell them apart.
