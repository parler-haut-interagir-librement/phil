# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Offer the pages of your application | Implement `Application\Contract\DestinationProvider` |
| Decide otherwise who edits | Implement `Application\Contract\MenuAccess` |
| Keep the menus elsewhere | Implement `Domain\Repository\OutlineRepository` |
| Act after a save | Listen to `MenuSaved` and `MenuReset` |
| Add icons, counts or attributes to the entries | Implement `MenuDecorator` of `phil/menu-bundle` |
| Change the pages | Override the templates of `@PhilMenuBuilderUi`, or give another `phil_menu_builder_ui.layout` |

A provider is found by autoconfiguration. For the two others, alias the port to your service after the import:

```yaml
# config/services.yaml
services:
    Phil\MenuBuilderUi\Application\Contract\MenuAccess: '@App\Menu\TeamMenuAccess'
```

To override a template, list a folder of yours before the one of the package, under the same namespace:

```yaml
# config/packages/twig.yaml
twig:
    paths:
        '%kernel.project_dir%/templates/menu-builder': PhilMenuBuilderUi
        '%kernel.project_dir%/vendor/phil/menu-builder-ui/templates': PhilMenuBuilderUi
```
