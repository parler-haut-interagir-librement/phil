# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Translate the contents of your application | Implement `Application\Contract\DocumentProvider` |
| Decide who translates and who approves | Implement `TranslationPolicy` of `phil/translation-bundle` |
| Decide otherwise when the site shows its links | Implement `Application\Contract\PageMode` |
| Publish again, or clear a cache, after a change | Listen to `Application\Event\SegmentChanged` |
| Add a check of the translations | Give a `Checker` of `phil/translation-memory` to `phil/translation-bundle` |
| Change the pages | Override the templates of `@PhilTranslationUi`, or give another `phil_translation_ui.layout` |

A provider is found by autoconfiguration. `SegmentChanged` is dispatched once the change is stored, for the pages of
this package only: the screen of `phil/translation-bundle` and the two commands do not dispatch it.

To override a template, list a folder of yours before the one of the package, under the same namespace:

```yaml
# config/packages/twig.yaml
twig:
    paths:
        '%kernel.project_dir%/templates/translation-ui': PhilTranslationUi
        '%kernel.project_dir%/vendor/phil/translation-ui/templates': PhilTranslationUi
```
