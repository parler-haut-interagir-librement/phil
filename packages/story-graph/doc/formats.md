# Formats

## The JSON form of a story

`Json\StoryWriter` writes a story as `{"version": 1, "story": {…}}` and `Json\StoryReader` reads it back to the same
story. It is the lossless form: everything a story holds is kept.

```json
{"version": 1, "story": {
    "id": "lesson-3", "revision": "1", "title": "Handling a complaint", "start": "Intro",
    "variables": {"readCase": false, "score": 0},
    "nodes": [
        {"id": "Intro", "body": "A customer calls…", "tags": ["opening"], "choices": [
            {"id": "read", "label": "Read the case", "target": "Case",
             "effects": [{"set": "readCase", "value": true}]},
            {"id": "decide", "label": "Decide now", "target": "Decision", "whenLocked": "show",
             "condition": {"version": 1, "condition":
                {"type": "fact.equals", "operands": {"fact": "var.readCase", "value": true}}}}
        ]},
        {"id": "Case", "body": "The file says…", "effects": [{"add": "score", "value": 1}],
         "choices": [{"id": "decide", "label": "Decide", "target": "Decision", "once": true}]},
        {"id": "Good", "kind": "ending", "outcome": "passed"}
    ]
}}
```

| Member | Of | Default |
|---|---|---|
| `id`, `start`, `nodes` | the story | required |
| `revision` | the story | `"1"` |
| `title`, `variables` | the story | none |
| `id` | a node | required |
| `kind` | a node | `"passage"`; else `"ending"` |
| `title`, `body`, `tags`, `effects`, `outcome`, `choices` | a node | none |
| `id`, `label`, `target` | a choice | required |
| `condition` | a choice | none; a rule in the versioned JSON form of `phil/rules` |
| `once`, `fallback` | a choice | `false` |
| `whenLocked` | a choice | `"hide"`; else `"show"` |
| `effects` | a choice | none; each `{"set": name, "value": v}` or `{"add": name, "value": n}` |

The writer puts members in this order and leaves out those holding their default, so one story always writes the same
text; `fingerprint()` is the SHA-256 of that text, fit for a revision. The reader is strict: an unknown member, a value
of the wrong kind, a version other than 1, JSON deeper than 64 levels, or a condition that `phil/rules` does not accept
refuses the whole story with `Exception\InvalidStory`, naming the JSON Pointer at fault; the bounds of `Limits` hold
while reading, the size of the source first. Conditions are read with the `ConditionTypes` given to the reader, and the
limits of `phil/rules` it is given bound each one.

## Stored readings

`Json\ReadingCodec` encodes a reading to versioned JSON and decodes it back:

```json
{"version": 1, "reading": {"story": "lesson-3", "revision": "1", "node": "Case",
  "variables": {"readCase": true, "score": 1}, "visits": [["Intro", 1], ["Case", 1]],
  "used": [], "turns": 1, "history": [["Intro", "read", "Case"]]}}
```

Visits and used choices are lists of pairs rather than objects, so that a node named `7` reads back as the text it is.
Every member is required, in this order; the decoder checks each one and the bounds of `Limits`, and throws
`Exception\InvalidReading` or `Exception\LimitExceeded`. It does not need the story: `Navigator` checks the reading
against the story when it is used. A stored reading carries the values of variables, which may say what a learner
chose: store it as the application stores the learner's answers.

## Twee 3

Twee is the text form of Twine stories. `Twee\TweeReader::read($source, $id = null)` gives a `Twee\TweeImport`: the
story and the notes of what it left out.

- Each passage becomes a node named after it, with its tags; the metadata block of a header (positions for the Twine
  editor) is checked as JSON and set aside; escapes in headers are read.
- Its links — `[[Target]]`, `[[Label|Target]]`, `[[Label->Target]]`, `[[Target<-Label]]` — become its choices, `c1`,
  `c2`… in their order. A line holding only links leaves the body; a link inside a sentence leaves its label in place.
- A passage without a link is an ending.
- `StoryTitle` gives the title; `StoryData` gives the identifier (its IFID) and the start, else the passage `Start`
  starts the story; without an IFID, `$id` is the identifier.
- Script and stylesheet passages, links to passages that do not exist, setters (`][…`) and text before the first
  passage are left out and noted with their line: at most 100 notes are kept, `noteCount` counts them all, and
  `isComplete()` says whether nothing was left out.
- The macros of story formats — Harlowe, SugarCube and others — are kept as text in the body and never run. Conditions
  and effects are the story's own, in its JSON form.

The reader refuses with `Exception\InvalidTwee`, naming the line: a source that is not UTF-8, a passage named twice or
with a name that is not a node identifier, a malformed header, `StoryData` that is not a JSON object, a missing start
or identifier, a label longer than 1,024 bytes. Carriage returns and a byte order mark are read.

`Twee\TweeWriter::write($story)` writes Twee that the reader reads back to the same Twee: `StoryTitle`, `StoryData`
with the story identifier as IFID — Twine expects a UUID — and the start, then one passage per node, its body with
lines beginning with `::` escaped, and one link per line after it, `[[Target]]` when the label is the target, else
`[[Label->Target]]`. Twee carries the text, the links and the tags only: titles of nodes, variables, effects,
conditions, the settings of choices, outcomes and the revision are not written, and a passage without choices reads
back as an ending. The writer refuses, with `Exception\InvalidTwee`, what Twee would read back otherwise: a body
holding `[[`, a label holding `|`, `[[`, `]]` or `][` or white space at an end, and a node named `StoryTitle` or
`StoryData` or tagged `script` or `stylesheet`.

## The canvas map

`Canvas\CanvasExporter` gives the map of a story as a JSON Canvas 1.0 document, as an array or as JSON, to open in a
canvas editor: one text node per node of the story, showing its title or identifier and the outcome of an ending, and
one edge per choice, labelled with the choice. Nodes are laid out in columns by their distance from the start, nodes
no choice reaches in a last column; the start is green (preset `4`) and endings purple (preset `6`). Bodies are not
copied. Canvas identifiers are `n1`, `n2`… and `e1`, `e2`… in the order of the story, so one story always gives the
same document. The map is a picture of the story, not a form it reads back from.
