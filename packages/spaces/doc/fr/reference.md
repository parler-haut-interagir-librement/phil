<!-- phil-dev source-sha256=43756562499ed1a35d8f896f49e52e205187efea359c0e6935e4fbe1aebfa2f4 -->
<!-- phil-dev source-sha256=0 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Spaces` | Le service : `state()`, `view()`, `enable()`, `disable()`, `configure()`, `reorderTabs()`, `setRoles()`, `resetRoles()`, `forget()`, `registry()`. |
| `SpaceView` | Ce qu'un espace montre : `activeModules()`, `isActive()`, `tabs()`, `settings()`, `setting()`, `rolesFor()`, `allows()`. |
| `ModuleRegistry` | Les modules installés, vérifiés en bloc : `fromArray()`, `has()`, `get()`, `all()`, `availableFor()`, `moduleOf()`, `dependentsOf()`, `dependencyOrder()`, `tabOrder()`. |
| `ModuleDefinition` | Ce qu'un module apporte : genres, dépendances, permissions, réglages, onglet ; `fromArray()`, `appliesTo()`, `setting()`. |
| `Permission` | Une permission d'un module et les rôles qui la détiennent par défaut. |
| `SettingDefinition`, `SettingType` | Un réglage, son type, ses bornes et sa valeur par défaut ; `check()` d'une valeur. |
| `Tab` | La route et le libellé de l'onglet d'un module, placé avant ou après d'autres modules. |
| `SpaceRef` | Un espace : un genre et un identifiant ; `key()`, `equals()`. |
| `SpaceState`, `ModuleState` | Ce qu'un espace a choisi, tel qu'il est gardé, avec sa version. |
| `SpaceTab` | Un onglet montré sur la page d'un espace. |
| `SpaceStateCodec` | Un état écrit comme un seul document JSON versionné, relu strictement. |
| `Identifier` | Les vérifications des noms, des permissions, des identifiants d'espaces, des routes et des libellés. |
| `Contract\SpaceStoreInterface`, `InMemorySpaceStore` | Où les espaces sont gardés, enregistrés sous la version lue. |
| `Event\ModuleEnabled`, `ModuleDisabled`, `ModuleConfigured`, `TabsReordered`, `PermissionRolesChanged` | Diffusés après l'enregistrement d'un changement. |
| `Exception\SpacesExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidModule`, `InvalidModuleRegistry`, `InvalidSpace`, `InvalidSetting`, `InvalidSpaceState` | Une définition, un registre, un identifiant, une valeur de réglage ou un état gardé refusé. |
| `Exception\UnknownModule`, `ModuleNotAvailable`, `ModuleDependencyMissing`, `ModuleStillRequired` | Un module non installé, qui ne s'applique pas à ce genre, à qui il manque des dépendances, ou dont on a encore besoin. |
| `Exception\ConcurrentModification` | L'espace a changé depuis sa lecture. |
