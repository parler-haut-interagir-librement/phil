# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Gate a choice on what the application knows — a quiz score, a date, a group | Pass a `Phil\Rules\Fact\FactSource` to `Navigator::choices()` and `choose()`, and name its facts in conditions |
| Add a kind of condition | Write a condition type of `phil/rules`, register it in the `ConditionTypes` given to `Json\StoryReader` |
| Allow larger stories or keep a longer history | Pass `Limits` to `Story`, `Json\StoryReader`, `Json\ReadingCodec` and `Twee\TweeReader` |
| Bound the conditions | Pass the limits of `phil/rules` to `Json\StoryReader` |
| Grade a reading | Read the `outcome` of the ending `Navigator::current()` gives, and the variables of the reading |
| Store stories and readings | Use the JSON forms, or map the public properties to columns |
| Show a story's map | Use `Canvas\CanvasExporter`, or walk `Story::$nodes` |

## What is stable

- The values of `NodeKind`, `WhenLocked`, `EffectKind`, `Check\FindingKind` and `Check\Severity`, and the reasons of
  `Exception\ChoiceUnavailable`: stable codes an application stores or translates.
- The facts a condition reads from the reading: `var.<name>`, `visits.<node>`, `story.node` and `story.turns`.
- Version 1 of the JSON form of stories and of readings: a later shape takes another version, and the readers say
  which they read.
- The identifiers `c1`, `c2`… that the Twee reader gives the links of a passage, in their order.

## Exceptions

Every exception implements `Exception\StoryGraphException`:

- `Exception\InvalidStory`: a story, or its JSON form, that breaks a rule of the model;
- `Exception\InvalidReading`: a reading, or its JSON form, that breaks a rule of the model, or a reading of another
  story or revision;
- `Exception\ChoiceUnavailable`: a choice not open where the reading stands, with its `reason`;
- `Exception\InvalidTwee`: a Twee source the reader refuses, or a story the writer cannot express;
- `Exception\LimitExceeded`: a bound of `Limits` crossed;
- `Exception\InvalidLimit`: a bound of `Limits` outside its range.

The messages name nodes, choices, variables and JSON Pointers, never the body of a node nor the value of a variable,
so that they may be logged.
