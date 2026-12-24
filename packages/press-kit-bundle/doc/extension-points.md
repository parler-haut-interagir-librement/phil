# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the kits elsewhere | Implement `Phil\PressKitBundle\Domain\Contract\PressKitStore` and alias it to your service |
| Serve the files of the media from elsewhere | Implement `Phil\PressKitBundle\Application\Contract\KitFiles` and alias it to your service |
| Change the page of a kit | Give your template with the option `template`, or override `@PhilPressKit/kit.html.twig` |
| Translate the archive | Give the headings of `press-kit.md` with the option `archive.headings` |
| Let journalists read a release before its embargo | Give them a link of your own, with `phil/share-links`, to a page that reads the kit from `PressKitStore` |
