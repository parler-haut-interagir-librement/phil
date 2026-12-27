# Attempt screens

## The pages

| Route | Path | Who | What |
|---|---|---|---|
| `phil_assessment_show` | `GET /{assessment}` | `phil_assessment.take` | The assessment, its limits, the person's attempts and the button that starts or resumes one |
| `phil_assessment_start` | `POST /{assessment}/start` | `phil_assessment.take` | Starts an attempt, or resumes the open one, within the attempts allowed |
| `phil_assessment_attempt` | `GET /attempt/{id}` | `phil_assessment.answer` | The attempt, every question on one page |
| `phil_assessment_answer` | `POST /attempt/{id}` | `phil_assessment.answer` | Saves the answers, checks one in interactive mode, or sends the attempt |
| `phil_assessment_result` | `GET /attempt/{id}/result` | `phil_assessment.view_results` | The result: why it ended, the total, the pass, each mark explained, the feedback and the expected answers |

The paths are under the prefix the application gives the routes. An assessment named `admin`, `attempt` or `grading`
would be hidden by the pages of the same name.

## Answering

The attempt page is one form, which works without JavaScript. Its buttons say what to do with the answers:

- **Save my answers** records every answer given, in deferred mode;
- **Check this answer**, beside each question in interactive mode, records that answer as the next try and shows its
  credit;
- **Send the attempt** records the answers given — in interactive mode, those that changed since their last try — and
  ends the attempt.

An answer cleared before saving or sending takes away the one recorded: an emptied field, choices all unchecked. A try
already made in interactive mode stays, and an empty answer is never checked. A question the page did not send — its
position is neither in `answers` nor in the hidden fields `shown[]` — keeps its answer. An answer the question cannot read is said beside it, in a `role="alert"` paragraph,
the question marked `aria-invalid`, and the other answers are kept; the page answers 422. A single choice that draws
its choices shows the attempt its draw, and refuses a choice the attempt was not shown as it refuses an unknown one. A form whose CSRF token is not
the bundle's is refused with 403. In certainty-based marking, each question asks how sure the person is.

## The deadline and the timer

The deadline is the server's: the start plus the time limit plus the person's extra time. The page says the time left
and the clock time it ends at, as the server computed them. Every answer is checked against the deadline and its grace;
an attempt read after them is closed at the deadline, as run out of time, and the answers recorded before are marked.

The Stimulus controller `phil--assessment-bundle--timer` counts the time down where it is shown, in a `time` element
that is not a live region, so that a screen reader is not interrupted every second. It says the time aloud through a
visually hidden `role="status"` paragraph only at 10, 5 and 1 minutes left and when the time runs out, in the page's
language, then sends the attempt; the server would close it anyway.

## The layout

Every page of the bundle extends one layout: by default `@PhilAssessment/layout.html.twig`, a whole HTML page in the
request's language with the viewport of a phone, which loads no script and no stylesheet of a third party. An
application names its own in `phil_assessment.layout`; that template defines the blocks `title` and `content`, and
loads the stylesheet of the PHIL UX kit and the timer's Stimulus controller from its AssetMapper:

```twig
{# templates/assessment/layout.html.twig #}
{% extends 'base.html.twig' %}

{% block title %}{% endblock %}
{% block body %}{% block content %}{% endblock %}{% endblock %}
```

## Accessibility

Each question is a `fieldset` whose `legend` is its stem, with its points and tries in a paragraph it is described by.
Every control has a label: the choices are radio buttons or checkboxes, a matching question a `select` per premise, an
ordering question a `select` per rank, the gaps of a text inputs named by their number, an essay a `textarea`. The order
of the page is the order of the attempt; the buttons are real buttons, reached by the keyboard in that order. The
feedback is a `role="status"` notice. The layout uses the classes of the PHIL UX kit — `isStack`, `isCluster`, `isCard`,
`isBadge`, `isVisuallyHidden` — and its `data-slot="alert"`, and holds at 375 pixels, with no table on the attempt page.

## What reaches the browser

The screens are built by `AttemptPresenter` from what each question shows: its options, never its expected answers. The
targets of a matching question and the items of an ordering question come in the order of the attempt's identifier, and
an ordering question never in its right order. The feedback of a question and its expected answers reach the page only
once its answer is final: the attempt ended, or in interactive mode its tries are used or a try got all the points. The
guidance of an essay is shown to its markers only.
