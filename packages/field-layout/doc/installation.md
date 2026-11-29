# Installation

```sh
composer require phil/field-layout
```

The package needs PHP 8.5 or later with `ext-mbstring`. It requires `phil/form-logic`, whose rules its conditions are,
and nothing else: it renders nothing and needs no framework. An application builds its form types from the placements,
and may replay the conditions in the browser with the Stimulus controller of `phil/form-logic`.
