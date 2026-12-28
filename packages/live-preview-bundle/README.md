# phil/live-preview-bundle

**Live preview in Symfony: the page beside its form, updated as you type, at the size of a phone or in its own window,
with nothing saved.**

phil/live-preview-bundle shows a content beside its form while someone edits it. The server renders the page with the
input of the form, through your own templates, and nothing is saved.

- **Several targets, several modes**: an article, an event, a newsletter, each as its page, its sharing card or its
  email.
- **Device sizes**: phone, tablet, desktop or your own, and a window of its own for a second screen.
- **Replaced in place** with Turbo morphing: the scroll stays where it was.
- **Back to the field**: a click on an element of the preview puts the focus in the field it shows. The attributes that
  allow it are never on the published page.
- **Checks in the panel**: what `phil/accessibility-check` finds, and the length of the title.
- **Safe**: only whoever may edit a content may preview it, no script of the page runs, and nothing is
  cached.

## Status

| Part | State |
|---|---|
| `PhilLivePreviewBundle` and its configuration `phil_live_preview` | Implemented and tested |
| Targets, modes, access, checks and Twig functions | Implemented and tested |
| The panel: controller, template and stylesheet | Implemented and tested in Chrome, tried once in Firefox 162; Safari is not tried yet |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Describing a target, showing the panel, leading back to a field. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Extension points](doc/extension-points.md) | The services to replace, the tags to add to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
Phil\LivePreviewBundle\PhilLivePreviewBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_live_preview.yaml
phil_live_preview: ~
```

Install the [recipes of the kit](doc/installation.md#the-recipes-of-the-kit), import the
[routes](doc/installation.md#the-routes), write a [`PreviewTarget`](doc/usage.md#describe-what-is-previewed),
then place the panel beside the form:

```twig
<div class="phil-live-preview-layout">
    <div>
        {{ form_start(form, {attr: {id: 'article-form'}}) }}
        {{ form_widget(form) }}
        {{ form_end(form) }}
    </div>
    {{ live_preview_panel('article', article.id, 'article-form') }}
</div>
```

## Requirements

PHP 8.5 or later and Symfony 8.2 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
