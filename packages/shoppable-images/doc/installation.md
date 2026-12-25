# Installation

```sh
composer require phil/shoppable-images
```

The package needs PHP 8.5 or later.

## The Stimulus controllers

Two controllers ship in `assets/`, with Stimulus 3 as their only dependency: `hotspots`, for the page that shows an
image, and `editor`, for the administration that places its hotspots. With AssetMapper and StimulusBundle, the
application maps the directory and enables them:

```yaml
# config/packages/asset_mapper.yaml
framework:
    asset_mapper:
        paths:
            assets/: ''
            vendor/phil/shoppable-images/assets: '@phil/shoppable-images'
```

```json
{
    "controllers": {
        "@phil/shoppable-images": {
            "hotspots": {
                "enabled": true,
                "fetch": "eager",
                "autoimport": { "@phil/shoppable-images/styles/shoppable-image.css": true }
            },
            "editor": {
                "enabled": true,
                "fetch": "lazy",
                "autoimport": { "@phil/shoppable-images/styles/shoppable-editor.css": true }
            }
        }
    }
}
```

The second block goes in `assets/controllers.json`. The controllers are then named `phil--shoppable-images--hotspots`
and `phil--shoppable-images--editor`, the names the renderers write. An application that writes its own CSS sets the
`autoimport` of a style sheet to `false`.

The renderers write no `style` attribute and no inline script, and the controllers need no `unsafe-inline`. AssetMapper,
though, imports a style sheet through a `data:` module: with a Content-Security-Policy whose `script-src` holds a
nonce, given to `importmap()`, `'strict-dynamic'` lets it through.
