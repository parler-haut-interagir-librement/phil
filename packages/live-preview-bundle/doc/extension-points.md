# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Preview a kind of content | Implement `PreviewTarget`; the tag `phil_live_preview.target` is added on its own |
| Check something else in the page | Implement `PreviewCheck`, with the tag `phil_live_preview.check`; 200 results are listed at most, and one that throws is logged and listed as a warning |
| Decide who may preview | Alias `PreviewAccess` to your own service |
| Change the rules of accessibility | Define the service `phil_live_preview.accessibility_checker` |
| Change the panel | Copy `panel.html.twig` to `templates/bundles/PhilLivePreviewBundle/`, and keep its `data-` attributes |

The interfaces are in `Phil\LivePreviewBundle\Application\Contract`.

## A policy for the accessibility

```yaml
# config/services.yaml
services:
    phil_live_preview.accessibility_checker:
        class: Phil\AccessibilityCheck\AccessibilityChecker
        arguments:
            - !service { class: Phil\AccessibilityCheck\Policy, arguments: { $background: '#fdf6e3' } }
```
