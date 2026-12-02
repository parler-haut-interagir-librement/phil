# Spaces

A space is any place of the application that enables modules: a group, an organization, a course. It is named by a
`SpaceRef`, a kind — a name, such as `group` — and the stable identifier the application gives it, 1 to 191 bytes of
printable UTF-8. The kinds are the application's; a module lists those it applies to.

## Enabling and disabling

```php
$club = new SpaceRef('group', 'chess-club');

$spaces->enable($club, 'members');
$spaces->enable($club, 'forum', ['slow_mode' => true]);   // settings set at the same time
$spaces->disable($club, 'forum');
```

`enable()` refuses a module that does not apply to the kind of the space (`ModuleNotAvailable`) and a module whose
dependencies are not active in the space (`ModuleDependencyMissing`, which names every one missing). `disable()`
refuses a module an active module of the space still requires (`ModuleStillRequired`, which names them): the
administrator disables the dependents first.

A module disabled loses its tab and its permissions at once. Its settings stay in the state, and its content stays
where its bundle keeps it; enabling it again brings both back. Each method returns whether anything changed:
enabling an enabled module with the same settings saves nothing and dispatches nothing.

## Settings

```php
$spaces->configure($club, 'forum', ['topics_per_page' => '50', 'welcome' => null]);
// ['topics_per_page', 'welcome']: the names of the settings that changed
```

A value is checked against its definition — a string of digits from a form becomes an integer — and `null` gives the
setting back its default. A setting the module does not declare, or a value it refuses, throws `InvalidSetting` and
nothing is saved. A module may be configured before it is enabled.

## Tabs

```php
$spaces->reorderTabs($club, ['members', 'forum']);
```

The tabs named come first, in this order, and the tabs of the other active modules follow in the default order of the
registry. A module without a tab is refused with `UnknownModule`, a module named twice with `InvalidSpace`; an empty
list gives the space back the default order. A tab named whose module is not active is not shown, and comes back in
place when the module is enabled again.

## Roles

```php
$spaces->setRoles($club, 'forum.post', ['organizer', 'moderator']);
$spaces->setRoles($club, 'forum.moderate', []);   // no role
$spaces->resetRoles($club, 'forum.post');         // the default roles of the module again
```

A space chooses which of its roles hold a permission, 32 roles at the most, for 1 024 permissions at the most; a
permission no installed module declares is refused with `UnknownModule`. The library never decides who holds a role:
the application knows who organizes or follows a space, and gives those roles when it asks.

## The view

```php
$view = $spaces->view($club);

$view->activeModules();                         // definitions, by name
$view->isActive('forum');
$view->tabs();                                  // list of SpaceTab: module, route, label
$view->settings('forum');                       // every setting, chosen or default
$view->setting('forum', 'slow_mode');
$view->rolesFor('forum.post');
$view->allows($rolesOfTheMember, 'forum.post');
```

A view reads the store once; every question after that is a lookup, for a page that asks several. A module is
**active** when the space enabled it, the application still installs it, it applies to the kind of the space and every
module it requires is active too — so a registry that changed since a space was configured never shows a module
without its dependencies. `allows()` is false for a permission whose module is not active, and for a permission no
installed module declares. A stored value the module no longer accepts — its bounds narrowed in a new version — reads
as the default.

## Versions and concurrent changes

Each change reads the state, applies itself and saves the result at the next version, telling the store which version
it read. When another change was saved in between, the store refuses with `ConcurrentModification` and nothing is
saved or dispatched: the caller reads again and decides whether the change still makes sense. The events go out only
after the save:

| Event | After |
|---|---|
| `Event\ModuleEnabled` | a module was enabled |
| `Event\ModuleDisabled` | a module was disabled |
| `Event\ModuleConfigured` | settings changed, with their names, never their values |
| `Event\TabsReordered` | the order of the tabs changed |
| `Event\PermissionRolesChanged` | the roles of a permission were chosen or reset |

Each carries the kind and the identifier of the space and the name of the module or the permission, nothing else.

## Storing a space

`Contract\SpaceStoreInterface` has three methods: `find()` the state of a space or null, `save()` when the stored
version is still the one read — a compare-and-set, by a row lock or a conditional `UPDATE … WHERE version = ?` — and
`remove()` when the group or the organization is deleted, which `Spaces::forget()` calls.

`SpaceStateCodec` writes a state as one JSON document and reads it back:

```json
{"format":1,"space":{"kind":"group","id":"chess-club"},"version":3,
 "modules":{"forum":{"enabled":true,"settings":{"slow_mode":true}}},
 "tabs":["members","forum"],"roles":{"forum.post":["organizer","moderator"]}}
```

Reading is strict and bounded — 1 MiB, 256 modules, 64 settings each, texts of 10 000 characters, 1 024 permissions
with 32 roles each, an unknown key refused — so that a row altered by hand never reaches the reads; anything else
throws `InvalidSpaceState`. It needs no registry: a module the application no longer installs is kept as stored, and
the view ignores it.
