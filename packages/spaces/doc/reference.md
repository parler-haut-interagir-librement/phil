# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Spaces` | The service: `state()`, `view()`, `enable()`, `disable()`, `configure()`, `reorderTabs()`, `setRoles()`, `resetRoles()`, `forget()`, `registry()`. |
| `SpaceView` | What a space shows: `activeModules()`, `isActive()`, `tabs()`, `settings()`, `setting()`, `rolesFor()`, `allows()`. |
| `ModuleRegistry` | The installed modules, checked as a whole: `fromArray()`, `has()`, `get()`, `all()`, `availableFor()`, `moduleOf()`, `dependentsOf()`, `dependencyOrder()`, `tabOrder()`. |
| `ModuleDefinition` | What a module brings: kinds, dependencies, permissions, settings, tab; `fromArray()`, `appliesTo()`, `setting()`. |
| `Permission` | A permission of a module and the roles that hold it by default. |
| `SettingDefinition`, `SettingType` | A setting, its type, bounds and default; `check()` of a value. |
| `Tab` | The route and label of a module's tab, placed before or after other modules. |
| `SpaceRef` | A space: a kind and an identifier; `key()`, `equals()`. |
| `SpaceState`, `ModuleState` | What a space chose, as stored, with its version. |
| `SpaceTab` | A tab shown on the page of a space. |
| `SpaceStateCodec` | A state as one versioned JSON document, read back strictly. |
| `Identifier` | The checks of names, permissions, space identifiers, routes and labels. |
| `Contract\SpaceStoreInterface`, `InMemorySpaceStore` | Where the spaces are kept, saved under the version read. |
| `Event\ModuleEnabled`, `ModuleDisabled`, `ModuleConfigured`, `TabsReordered`, `PermissionRolesChanged` | Dispatched after a change is saved. |
| `Exception\SpacesExceptionInterface` | Every exception of the package. |
| `Exception\InvalidModule`, `InvalidModuleRegistry`, `InvalidSpace`, `InvalidSetting`, `InvalidSpaceState` | A definition, a registry, an identifier, a setting value or a stored state refused. |
| `Exception\UnknownModule`, `ModuleNotAvailable`, `ModuleDependencyMissing`, `ModuleStillRequired` | A module not installed, not for this kind, missing its dependencies, or still needed. |
| `Exception\ConcurrentModification` | The space changed since it was read. |
