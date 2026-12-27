# Extension points

| To… | Do this |
|---|---|
| Describe a kind of space | Implement `SpaceKindInterface`; tag `phil_spaces.kind`, or autoconfiguration. |
| Add a module | Declare a `Phil\Spaces\ModuleDefinition` in the configuration or as a service; tag `phil_spaces.module`, or autoconfiguration. |
| Keep the choices elsewhere | Implement `Phil\Spaces\Contract\SpaceStoreInterface` and give your service the id `phil_spaces.store`. |
| Let others manage a space | Add a voter that grants `PHIL_SPACES_MANAGE` on a `SpaceRef`. |
| Change the look of the pages | Name your layout in `pages.layout`, or override a template in `templates/bundles/PhilSpacesBundle/`. |
| Change the words of the pages | Override the domain `phil_spaces` in your `translations/`. |

## Events

The library dispatches them after each change, with identifiers only: `ModuleEnabled`, `ModuleDisabled`,
`ModuleConfigured`, `PermissionRolesChanged` and `TabsReordered`, in `Phil\Spaces\Event`. None names the person who made
the change; a listener that needs it reads the security token.

## Stability

Until 1.0, any of these may change in a minor version, and the [changelog](../CHANGELOG.md) says so. The classes not
named here are internal.
