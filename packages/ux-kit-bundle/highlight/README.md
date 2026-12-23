# Highlight

The words searched for, marked in a text whatever their case and their accents.

```twig {"preview":true}
<twig:Highlight text="The Café of the École des beaux-arts" terms="cafe ecole" />
```

## Installation

::: installation

## Usage

```twig
<twig:Highlight :text="result.title" :terms="query" />
```

## Examples

### While a word is typed

A term matches a whole word; with `isWholeWord` false, it matches inside one too.

```twig {"preview":true}
<twig:Highlight text="Montréal, Mont-Royal" terms="mont" :isWholeWord="false" />
```

### Phrases

A list keeps its phrases whole.

```twig {"preview":true}
<twig:Highlight text="New York and the new York" :terms="['New York']" />
```

## Accessibility

Native `mark` elements. Most screen readers do not say them: a page of results names what was searched in its heading. The text is escaped and never brings HTML of its own; a script that marks a list as it is typed takes its parts from `highlight_core.js`, and writes each as text.
