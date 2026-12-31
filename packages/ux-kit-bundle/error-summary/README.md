# ErrorSummary

The errors of a form gathered above it, each a link to its control.

```twig {"preview":true}
<twig:ErrorSummary title="There is a problem" :errors="{email: 'Enter an email address', 'plan-monthly': 'Choose a plan'}" />
```

## Installation

::: installation

## Usage

```twig
<twig:ErrorSummary title="There is a problem" :errors="{email: 'Enter an email address', 'plan-monthly': 'Choose a plan'}">
    <p>Correct these fields, then send the form again.</p>
</twig:ErrorSummary>
```

The keys of `errors` are the identifiers of the controls; a message or a list of messages goes with each. For a group of
radios or checkboxes, the key is the first of them, as with the `for` of a `Field`.

## Accessibility

Nothing is written without an error. The summary takes the focus once shown, so that the keyboard and a screen reader
start from it, and its alert is announced as it appears; `focus` turns the focus off, for a summary shown while the
person types. A link focuses its control and scrolls the legend of its set, or else its label, into view, where the
jump of the browser alone would hide the question above the top of the screen. When both do not fit, the control that
has the focus is the one shown.
