# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Add a module | Declare a `ModuleDefinition` in the bundle that provides it, or a list entry in the configuration, and give it to the `ModuleRegistry`. |
| Choose the kinds of space | Name them in `SpaceRef` and in the `kinds` of the modules; the library knows none of its own. |
| Choose the roles | Name them in the default roles of the permissions and pass the roles of a member to `SpaceView::allows()`. |
| Keep the spaces elsewhere | Implement `Contract\SpaceStoreInterface` as a compare-and-set on the version, and pass it to `Spaces`. |
| Keep a space in one column | Write it with `SpaceStateCodec::encode()` and read it with `decode()`. |
| Clear a cache or journal a change | Listen to `Event\ModuleEnabled`, `ModuleDisabled`, `ModuleConfigured`, `TabsReordered` and `PermissionRolesChanged` on the PSR-14 dispatcher. |
| Catch every error of the package | Catch `Exception\SpacesExceptionInterface`. |
