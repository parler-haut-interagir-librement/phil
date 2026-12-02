# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/spaces` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-02

### Added

- `ModuleDefinition`: what a module brings to a space — name, label, the kinds of space it applies to (every kind
  when none), the modules it requires, its permissions, its settings and its tab —, checked when built, 16 kinds,
  16 dependencies, 64 permissions and 64 settings at the most; `fromArray()` for a YAML or JSON configuration, strict
  and bounded.
- `Permission`, named after its module (`forum.post`) with the roles that hold it by default; `SettingDefinition`
  and `SettingType`: yes or no, a whole number between bounds, a text up to a length, or one of a list, the default
  checked against the bounds and a value from a form read as its type; `Tab`, a route and a label placed before or
  after other modules, a module the application does not install being ignored.
- `ModuleRegistry`: 256 modules at the most, checked as a whole — each name once, each dependency installed and
  applying to every kind its dependent applies to, no cycle of dependencies — with the default order of the tabs from
  their before and after, the order given deciding the rest; `fromArray()`, `availableFor()`, `moduleOf()` a
  permission, `dependentsOf()`, `dependencyOrder()`.
- `Spaces`: `enable()` with settings, checking the kind and the dependencies; `disable()`, refused while an active
  module requires it, keeping the settings; `configure()`, null giving a setting back its default; `reorderTabs()`;
  `setRoles()` and `resetRoles()` of a permission, 1 024 permissions at the most; `forget()`; each change saved
  under the version read, then dispatched.
- `SpaceView`: the active modules of a space — enabled, installed, applying to its kind, their dependencies active
  —, its tabs with those it ordered first, the settings with their defaults, a value no longer accepted reading as the
  default, `rolesFor()` and `allows()` of a permission.
- `SpaceRef`, `SpaceState`, `ModuleState` and `SpaceTab`; `Event\ModuleEnabled`, `ModuleDisabled`,
  `ModuleConfigured`, `TabsReordered` and `PermissionRolesChanged`, with identifiers and names only.
- `Contract\SpaceStoreInterface`, a compare-and-set on the version, and `InMemorySpaceStore`; `SpaceStateCodec`, a
  state as one versioned JSON document of 1 MiB at the most, read back strictly.
- `Identifier`, for names, permissions, space identifiers, routes and labels; `Exception\SpacesExceptionInterface`,
  `InvalidModule`, `InvalidModuleRegistry`, `InvalidSpace`, `InvalidSetting`, `InvalidSpaceState`, `UnknownModule`,
  `ModuleNotAvailable`, `ModuleDependencyMissing`, `ModuleStillRequired` and `ConcurrentModification`.
- The fuzz targets `space-state` and `module-definition`, and the benchmark `SpacesBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
