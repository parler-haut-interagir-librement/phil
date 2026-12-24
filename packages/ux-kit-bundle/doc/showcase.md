# The showcase

The bundle can serve the pages of the recipes: a list, then for each recipe its example rendered, its variants, its
playground, its props and its files. They come from the README, the `manifest.json` and the `component.json` of each
recipe: nothing is written twice. The showcase is off by default, and no route is loaded until the application imports it.

## Turning it on

```yaml
# config/packages/phil_ux_kit.yaml
phil_ux_kit:
    showcase:
        enabled: true
```

```yaml
# config/routes/phil_ux_kit.yaml
phil_ux_kit_showcase:
    resource: '@PhilUxKitBundle/config/routes.php'
    prefix: /components
```

It needs `symfony/routing`, `symfony/twig-bundle` and the recipes its pages call, `badge`, `breadcrumb`, `collapsible`,
`copy-button`, `playground`, `preview`, `scroll-area` and `skip-link`: a missing one is in the warning of
[the recipes a bundle calls](installation.md#the-recipes-a-bundle-calls). An example renders only where its recipe is
installed too; otherwise the page shows its code and says so, and the reason goes to the `phil_ux_kit` channel, at the
`info` level.

Import the routes only where the showcase is on: without its services, they answer with an error. To keep the pages out of
production, put both files under `when@dev`; to keep them from the public, put their prefix behind the `access_control`
of the application.

| Route | Address | Page |
|---|---|---|
| `phil_ux_kit_showcase` | `/` | The list of the recipes |
| `phil_ux_kit_showcase_recipe` | `/{recipe}` | A recipe |
| `phil_ux_kit_showcase_playground` | `/{recipe}/playground` | Its example with the props chosen, `?props[variant]=danger` |
| `phil_ux_kit_showcase_frame` | `/{recipe}/frame` | Its example alone, for the frame whose width the reader changes |

## The configuration

```yaml
phil_ux_kit:
    showcase:
        enabled: true
        directory: null                # the kit shown; this one when null
        translations_directory: null   # the translations the kit does not have; needs symfony/yaml
        translation_domain: null       # the domain of the texts of the examples; the default one when null
        left_out_lines:                # lines of an example not to render, for a file the site does not have
            before-after: ['logo="/logo.svg"']
```

`translations_directory` holds, for the recipe `button` in French, `button.fr.md`, a README, and `button.fr.yaml`, the
descriptions of its props by name. The README of the kit in that language comes first when there is one. What has no
translation is shown in English, and marked as English.

## The pages of the site

The pages extend `@PhilUxKit/layout.html.twig`, which loads no script. Without one, everything can be read, and the
playground has its button. For the components to move, replace the layout in
`templates/bundles/PhilUxKitBundle/layout.html.twig`, or fill its block `javascripts` with the importmap of the
application, its Stimulus controllers included. The frame replaces the block `body` of the layout: keep that block around
the header and the footer of the site.

With `phil/markup-bundle`, the Markdown of the READMEs becomes HTML, purified: allow the format `markdown` in its
configuration. With `phil/highlight-bundle`, the code is coloured. Without them, both are shown as they are written,
escaped.

A Content Security Policy must allow `frame-src 'self'` and `connect-src 'self'`; a header `X-Frame-Options: DENY`, or
`frame-ancestors 'none'`, on the pages of the showcase leaves the frame empty.

## What a request may change

The playground takes the values a prop offers, and no other: an unknown prop or value is ignored. The template of an
example comes from the kit alone; the choices reach it as variables, so that no request writes a template in the cache of
Twig.

An example never starts open nor playing: `open` and `autoplay` are taken out, with the props its manifest closes. Its
identifiers and the names of its fields have a suffix of their own, so that two examples of a page do not mix.

## The manifest of a recipe

The section `showcase` of a `component.json`, optional, says what the page cannot guess:

| Key | |
|---|---|
| `isWide` | `true` for an example that needs the width: its variants one under the other, and a frame to resize |
| `isFramed` | `true` for a recipe that takes the whole page: rendered in the frame alone, without variants nor playground |
| `closed` | The props to leave at `false` in the examples, besides `open` and `autoplay` |
| `values` | The values to offer for a prop whose type lists none |

## Known limits

- With a subdirectory for the components, an example that names a controller, as `celebration#play`, keeps the name the
  controller has without it.
- An example that reads a variable or a route of the application shows its code alone.
