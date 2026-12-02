<!-- phil-dev source-sha256=d767b66ec0f1541343a5ac5aee4815bbe547aaad99c689f635f641ec04ea6e00 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/spaces` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-02

### Ajouté

- `ModuleDefinition` : ce qu'un module apporte à un espace — nom, libellé, genres d'espaces où il s'applique (tous
  quand il n'y en a aucun), modules dont il a besoin, permissions, réglages et onglet —, vérifié à la construction, avec
  16 genres, 16 dépendances, 64 permissions et 64 réglages au plus ; `fromArray()` pour une configuration YAML ou JSON,
  stricte et bornée.
- `Permission`, nommée d'après son module (`forum.post`) avec les rôles qui la détiennent par défaut ;
  `SettingDefinition` et `SettingType` : oui ou non, un nombre entier entre des bornes, un texte d'une longueur
  maximale, ou un choix dans une liste, la valeur par défaut vérifiée d'après les bornes et une valeur venue d'un
  formulaire lue selon son type ; `Tab`, une route et un libellé placés avant ou après d'autres modules, un module que
  l'application n'installe pas étant ignoré.
- `ModuleRegistry` : 256 modules au plus, vérifiés en bloc — chaque nom une seule fois, chaque dépendance installée et
  applicable à chaque genre auquel son dépendant s'applique, aucun cycle de dépendances — avec l'ordre par défaut des
  onglets d'après leurs « avant » et leurs « après », l'ordre donné décidant du reste ; `fromArray()`,
  `availableFor()`, `moduleOf()` une permission, `dependentsOf()`, `dependencyOrder()`.
- `Spaces` : `enable()` avec des réglages, en vérifiant le genre et les dépendances ; `disable()`, refusée tant qu'un
  module actif en a besoin, en gardant les réglages ; `configure()`, `null` redonnant à un réglage sa valeur par
  défaut ; `reorderTabs()` ; `setRoles()` et `resetRoles()` d'une permission, 1 024 permissions au plus ; `forget()` ;
  chaque changement enregistré sous la version lue, puis diffusé.
- `SpaceView` : les modules actifs d'un espace — activés, installés, applicables à son genre, leurs dépendances
  actives —, ses onglets avec ceux qu'il a mis en premier, les réglages avec leurs valeurs par défaut, une valeur qui
  n'est plus acceptée se lisant comme la valeur par défaut, `rolesFor()` et `allows()` d'une permission.
- `SpaceRef`, `SpaceState`, `ModuleState` et `SpaceTab` ; `Event\ModuleEnabled`, `ModuleDisabled`,
  `ModuleConfigured`, `TabsReordered` et `PermissionRolesChanged`, avec des identifiants et des noms seulement.
- `Contract\SpaceStoreInterface`, une comparaison suivie d'une écriture sur la version, et `InMemorySpaceStore` ;
  `SpaceStateCodec`, un état écrit comme un seul document JSON versionné de 1 Mio au plus, relu strictement.
- `Identifier`, pour les noms, les permissions, les identifiants d'espaces, les routes et les libellés ;
  `Exception\SpacesExceptionInterface`, `InvalidModule`, `InvalidModuleRegistry`, `InvalidSpace`, `InvalidSetting`,
  `InvalidSpaceState`, `UnknownModule`, `ModuleNotAvailable`, `ModuleDependencyMissing`, `ModuleStillRequired` et
  `ConcurrentModification`.
- Les cibles de fuzz `space-state` et `module-definition`, et le banc d'essai `SpacesBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
