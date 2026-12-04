# Twig

With TwigBundle installed, the bundle registers three functions:

| Function | Gives |
|---|---|
| `milestones_goal(goalId)` | The `GoalDefinition`: the goal of `phil/milestones`, its start, and `label(milestoneId)`. |
| `milestones_progress(goalId)` | The `Progress` of the goal, as `Milestones::progress()` gives it. |
| `milestones_bar(goalId, context = {})` | The template `@PhilMilestones/progress.html.twig`, rendered. |

```twig
{{ milestones_bar('pledges', {title: 'Our campaign', texts: {next: 'Next stretch goal', reached: 'Unlocked'}}) }}

{% set progress = milestones_progress('pledges') %}
<p>{{ progress.value }} raised, {{ progress.remaining ?? 0 }} to go.</p>
```

## The progress bar

The template shows a section headed by `title` (the goal's identifier by default), a `<progress>` element toward the
next published milestone with its `<label>`, then the list of the milestones shown: the published ones, and the hidden
ones once unlocked, each unlocked one marked `data-unlocked`. When no published milestone is left to reach, a sentence
says so in place of the bar.

| Variable | Default | Meaning |
|---|---|---|
| `title` | the goal's identifier | The heading. |
| `texts.next` | `Next milestone` | The words before the next milestone's label. |
| `texts.reached` | `Unlocked` | The words beside an unlocked milestone. |
| `texts.complete` | `Every published milestone is reached` | The sentence when no published milestone is left. |

The classes (`milestones`, `milestones-title`, `milestones-next`, `milestones-count`, `milestones-list`,
`milestones-item`, `milestones-label`, `milestones-threshold`, `milestones-reached`, `milestones-complete`) carry no
style of their own. Override the template as any bundle template, in
`templates/bundles/PhilMilestonesBundle/progress.html.twig`, to translate it or shape it otherwise.
