# Reference

## Services

| Service | What it is |
|---|---|
| `Phil\Spaces\Spaces` | The library's service: turn on, turn off, configure, order the tabs, give the roles, forget. Public. |
| `Phil\Spaces\ModuleRegistry` | Every module, from the configuration then from the tagged services. Public. |
| `Phil\Spaces\Contract\SpaceStoreInterface` | The store, remembered for the length of a request. Public. |
| `phil_spaces.store` | The store itself: Doctrine or memory. |
| `SpaceAccess` | What a person may do in a space: `manages()`, `allows()`. Public. |
| `SpaceAdministration` | The changes of the pages, each refused when the space changed since it was shown; it checks no right. Public. |

## Classes

| Class | Role |
|---|---|
| `Application\Contract\SpaceKindInterface` | A kind of space, described by the application. |
| `Application\SpaceKinds` | The kinds described, by name. |
| `Application\TabMove` | Up or down. |
| `Application\Exception\DuplicateSpaceKind` | Two services describe the same kind. |
| `Domain\Model\StoredSpace` | The row of a space, in `phil_spaces_space`. |
| `Infrastructure\Doctrine\DoctrineSpaceStore` | The store, by a conditional update on the version. |
| `Infrastructure\RequestSpaceStore` | Remembers the spaces read until the end of the request or message. |
| `Infrastructure\DependencyInjection\ModuleRegistryFactory` | Builds the registry. |
| `Infrastructure\Security\SpaceVoter` | The permissions of the modules, and `PHIL_SPACES_MANAGE`. |
| `Infrastructure\Twig\SpacesExtension` | `space_ref(kind, id)` and `space_view(kind, id)`. |
| `Infrastructure\Http\SpaceModulesController` | The pages. |
| `Infrastructure\Http\SpaceGuard` | The right and the CSRF token of every page. |
| `Infrastructure\Http\ModuleList` | What the page of the modules lists. |
| `Infrastructure\Http\ModuleLabels` | The words of the modules. |
| `Infrastructure\Http\SettingsForm` | The settings as fields, and back. |

## Routes

| Route | Method |
|---|---|
| `phil_spaces_modules` | `GET` |
| `phil_spaces_module_enable`, `phil_spaces_module_disable` | `POST` |
| `phil_spaces_module_settings`, `phil_spaces_module_permissions` | `GET`, `POST` |
| `phil_spaces_tab_move`, `phil_spaces_tabs_reset` | `POST` |

A change answers `303`. A space changed meanwhile answers `409`, a value or a change refused `422`, a wrong CSRF token
or a form cut short `400`, a person who does not manage the space `403`. A space that does not exist answers `404`, only
to someone your own voter admits everywhere.

## Bounds

The library sets them: 256 modules, 64 settings and 64 permissions per module, 1,024 permissions given by a space. The
choices of one space hold in 1 MiB; beyond, the change is refused.
