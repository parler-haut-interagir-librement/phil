# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/story-graph` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-11-28

### Added

- `Story`, `Node`, `NodeKind`, `Choice`, `WhenLocked`, `Effect` and `EffectKind`: a branching story checked whole —
  unique nodes, start and targets held, effects on declared variables of their kind — within its `Limits`.
- `Navigator`: a reading started, the choices it sees — locked ones hidden or shown with their explanation, once-only
  ones left out once used, fallbacks open only when nothing else is —, a choice taken with its effects and those of
  its target, and a reading of an earlier revision adopted.
- `Reading`, `Step` and `ChoiceOption`, and `ReadingFacts`: the facts `var.<name>`, `visits.<node>`, `story.node` and
  `story.turns`, then the application's.
- `Check\GraphChecker`, `Check\Report`, `Check\Finding`, `Check\FindingKind` and `Check\Severity`: dead ends, unknown
  variables and nodes in conditions, unreachable nodes, traps, stalls, a missing ending and loops, in linear time.
- `Json\StoryReader` and `Json\StoryWriter`: the versioned JSON form of a story, strict, bounded and fingerprinted, its
  conditions in the form of `phil/rules`.
- `Json\ReadingCodec`: readings as versioned JSON, every member checked.
- `Twee\TweeReader`, `Twee\TweeImport` and `Twee\TweeWriter`: Twee 3 read, with what is left out noted, and written so
  that it reads back to itself.
- `Canvas\CanvasExporter`: the map of a story as a JSON Canvas 1.0 document.
- The exceptions `StoryGraphException`, `InvalidStory`, `InvalidReading`, `ChoiceUnavailable`, `InvalidTwee`,
  `LimitExceeded` and `InvalidLimit`.
- The fuzz targets of the JSON readers and of the Twee reader, and the benchmark of choices, of the checker and of
  the readers.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
