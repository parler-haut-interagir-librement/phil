# Extension points

| Point | How |
|---|---|
| A recipe's markup | Once installed, the component is the application's code: change it in `templates/components/` |
| A component of one's own | The rules of the kit, in [Pitfalls](pitfalls.md), HTML of the users included |
| A component's root | Any attribute given to the component goes on its root; a `class` is added to its own |
| The look | phil-ux's tokens and layers, overridden in the application's stylesheet |
| The headline's timing | The `pause`, `duration` and `loop` props; the button's text, `pauseLabel` and `playLabel` |
| The choice of the illustration | The `seed` prop: a day of the year, an identifier, a fixed number in tests |
| The content of the coming soon page | The `content` block |
| More fields in a sign-in or sign-up form | The `content` block of `LoginForm` and `SignupForm`; their field names and identifiers as props |
| The colours of the series of a chart | The tones of phil-ux, `isPrimary` to `isNeutral`, whose `--phil-tone-*` tokens the application's stylesheet overrides; the dashes on `[data-slot="chart-line"].isInfo` and the others |
| The names of the copies | The `ux_toolkit` configuration of the application: directories and subdirectory |
| The names a bundle calls the recipes by | `phil_ux_kit.components.subdirectory`, that of `ux_toolkit` when null: see [Installation](installation.md#the-recipes-a-bundle-calls) |
| The page of the bundles | The blocks of `@PhilUxKit/layout.html.twig`, or `templates/bundles/PhilUxKitBundle/layout.html.twig` in its place |
| The showcase of the recipes | `phil_ux_kit.showcase`, off by default, and the section `showcase` of a `component.json`: see [The showcase](showcase.md) |
| The texts of a recipe | Its props and blocks: `closeLabel`, `label`, `text`, `pauseLabel`, `placeholder`…; for all the pages, the messages of the `phil_ux_kit` domain in the catalog of the application |
| A recipe of the Common kit | Installed from the Common kit, with `--kit=common` |
| What the browser does natively | `dialog`, `sheet` and `AlertDialog` carry `closedby="closerequest"`, the first two `closedby="any"` with `isLightDismiss`, all three `command` and `commandfor`; the controller `dialog` runs only what the browser does not, as `hasInvokers()` and `hasLightDismiss()` detect |
| The props of a picture for an object of the application | A service implementing `Phil\UxKitBundle\Application\Contract\PicturePropsProvider`, tagged `phil_ux_kit.picture_props` by autoconfiguration, which `picture_props()` asks |
| The graph of the page | A `NodeCollector` of `phil/structured-data`, which the `ImageObject` of a structured image joins instead of a script of its own |
| How much a person is celebrated | `data-celebrations="all"`, `discreet` or `none` on the root, or on any ancestor of a `Celebration`; with phil/settings-bundle, a choice of the `display` section whose `html_attribute` is `celebrations`: see the README of the recipe |
| What a celebration says | `message`, or `messages` for words in turn: those of `celebration_messages()`, or the application's own, translated by its translator |
| The look of the site in a celebration | `shapes`, the images confetti fall in, and `mascot`, the image that hops across the screen, served by the site |
| Sounds and vibration | `sounds`, the button with which the person turns the sounds on, labelled by `soundLabel`; `vibrate` |
| A celebration played by a bundle | `celebrate()` in a Turbo Stream response, on a Mercure topic or in the page, or `Phil\UxKitBundle\Application\CelebrationStream` injected to render the same stream in PHP |
| The holidays of the seasonal decor | `phil_ux_kit.seasonal.holidays`: each a rule of phil/almanac, its days or its `until`, its decor and whether it is sober; `phil_ux_kit.seasonal.enabled` turns it on: see the README of `SeasonalDecor` |
| The colours of a seasonal decor | `data-seasonal-decor-colors-value`, custom properties separated by spaces, in place of the colours of the decor |
| A game of the seasonal decor | `eggs`, and the elements of the page marked `data-egg-nest` where they hide; `code`, the keys of the secret code, empty to turn it off |
| What follows a podium or a scratch card | The events `podium:risen` and `scratch-card:revealed`, and `effect`, which plays the `Celebration` of the page |
| The browser suite of another kit | Extend `Phil\UxKitBundle\Test\BrowserTestCase` and give it a `RecipesPage`: see [Testing](testing.md#for-another-kit) |
