# Checking a story

`Check\GraphChecker::check($story)` reads the graph as if every condition could pass — a node is reachable when some
path of choices leads to it — and gives a `Check\Report`. It runs in time linear in the nodes and the choices, without
recursion, so the largest story the limits allow is checked in one call: an editor may check a story at each save.

```php
use Phil\StoryGraph\Check\GraphChecker;
use Phil\StoryGraph\Check\Severity;

$report = new GraphChecker()->check($story);

if ($report->hasErrors()) {
    foreach ($report->of(Severity::Error) as $finding) {
        // $finding->kind->value, $finding->nodes, $finding->choice, $finding->subject
    }
}
```

## Findings

| Kind | Severity | Found when |
|---|---|---|
| `dead-end` | Error | A passage holds no choice: the reader cannot leave it, and it is not an ending |
| `unknown-variable` | Error | A condition reads `var.<name>` of a variable the story does not declare; `subject` names it |
| `unknown-node` | Error | A condition reads `visits.<node>` of a node the story does not hold; `subject` names it |
| `unreachable` | Warning | No path of choices leads to the node from the start |
| `trap` | Warning | The node is reachable, yet no ending can be reached from it; not reported for a dead end, nor when the story has no ending |
| `may-stall` | Warning | Every choice of the passage holds a condition or may be taken once: the reader may find none open; an unconditioned, repeatable choice — a fallback, say — clears it |
| `no-ending` | Warning | The story holds no ending, as an endless hub may mean to |
| `cycle` | Notice | Nodes lead back to one another, or a node to itself: one finding per loop, its nodes in the order of the story |

The report lists errors, then warnings, then notices, each in the order of the story. `Finding::toArray()` gives a
finding as plain values — kind, severity, nodes, choice, subject — for an API or a log; the kinds are stable codes an
application translates. `Report::ofKind()` filters by kind and `Report::isClean()` says whether nothing was found.

A loop is allowed: a lesson that sends a reader back to the case until they have read it, a hub a gamebook returns
to. It is reported so that the author knows, never refused.
