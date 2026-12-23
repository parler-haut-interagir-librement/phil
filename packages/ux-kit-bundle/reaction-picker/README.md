# ReactionPicker

The other reactions of `phil/reactions-bundle`: a disclosure of buttons grouped under their headings, which work with
no script. The picker controller of the bundle adds a search by label, the arrow keys, Home, End and Escape. It is
written inside the form that receives the buttons.

```twig {"preview":true}
<twig:ReactionPicker label="More reactions" :groups="[{label: 'Emojis', options: [{label: 'Like', emoji: '👍', image: null, imageAlt: null, attributes: {name: 'react', value: 'like'}}]}]" />
```

## Installation

::: installation

## Usage

```twig
<form method="post">
    <twig:ReactionPicker label="More reactions" :groups="groups" />
</form>
```

## Texts

The words come from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page;
the application overrides any of them in its own catalog: `reaction_picker.search`, `reaction_picker.empty` and
`reaction_picker.results`. `searchLabel`, `emptyLabel` and `resultsLabel` replace one for a single page. `{count}` is
replaced by the number of reactions shown. They are worded as those of `phil/reactions-bundle`.
