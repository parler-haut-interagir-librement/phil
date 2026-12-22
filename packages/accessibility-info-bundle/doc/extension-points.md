# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the information elsewhere | Alias `Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore` to your own service |
| Keep the sealed needs elsewhere | Alias `Phil\AccessibilityInfoBundle\Domain\Contract\AccessNeedsStore` to your own service |
| Seal the needs another way | Name your `AccessNeedsSealer` in `access_needs.sealer`; it binds the context as associated data |
| Decide who organises an event | Write a voter on `organizer.attribute`; its subject is the key |
| Dress the pages | Set `layout` to your own layout, or override `@PhilAccessibilityInfo/page.html.twig` and `organizer.html.twig` in `templates/bundles/PhilAccessibilityInfoBundle/` |
| Word the pages | Override the messages of the `phil_accessibility_info` domain |
