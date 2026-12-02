<!-- phil-dev source-sha256=15431e681ffb23d3014f20aeeb23c3fbe2b9451b230addc5fbe540bcec9bd92c -->
<!-- phil-dev source-sha256=0 -->
# Modules

Un module est une fonctionnalité qu'un espace peut activer : un forum, des sondages, un catalogue de cours, une
bibliothèque de fichiers. Le bundle qui le fournit le déclare une seule fois, comme une `ModuleDefinition` ;
l'application donne chaque définition à un seul `ModuleRegistry`.

## Une définition

```php
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\Permission;
use Phil\Spaces\SettingDefinition;
use Phil\Spaces\Tab;

new ModuleDefinition(
    'forum',                                   // the name, as the spaces and the permissions use it
    'spaces.module.forum',                     // a label, or a translation key the page translates
    kinds: ['group', 'organization'],          // where it applies; none means every kind of space
    requires: ['members'],                     // modules a space enables first
    permissions: [
        new Permission('forum.post', ['member', 'organizer']),
        new Permission('forum.moderate', ['organizer']),
    ],
    settings: [
        SettingDefinition::boolean('slow_mode', false),
        SettingDefinition::integer('topics_per_page', 20, 5, 100),
        SettingDefinition::text('welcome', '', 500),
        SettingDefinition::choice('layout', 'list', ['list', 'cards']),
    ],
    tab: new Tab('space_forum', 'spaces.tab.forum', before: ['members'], after: ['courses']),
);
```

Un nom — d'un module, d'un genre d'espace, d'un réglage, d'un rôle ou d'un choix — compte de 1 à 64 lettres
minuscules, chiffres ou `_`, et commence par une lettre. Un libellé compte de 1 à 200 caractères UTF-8 imprimables. Une
définition contient au plus 16 genres, 16 dépendances, 64 permissions et 64 réglages ; tout le reste est refusé avec
`InvalidModule`.

### Permissions

Une permission est le nom de son module, un point et une action : `forum.post`. Un module ne déclare que ses propres
permissions. Chacune nomme les rôles d'un espace qui la détiennent jusqu'à ce que l'espace en choisisse d'autres, 32 au
plus. Les rôles sont ceux de l'application : `member`, `organizer`, `teacher`, `learner` — tous ceux que ses espaces
connaissent.

### Réglages

| Type | Construit par | Une valeur |
|---|---|---|
| Oui ou non | `SettingDefinition::boolean($name, $default)` | `true` ou `false` ; `"1"`, `"0"`, `"true"`, `"false"`, `1` et `0` tels qu'un formulaire les envoie |
| Un nombre entier | `SettingDefinition::integer($name, $default, $min, $max)` | un entier, ou une chaîne de chiffres, entre les bornes, dans ±1 000 000 000 |
| Un texte | `SettingDefinition::text($name, $default, $maxLength)` | de l'UTF-8 d'au plus `$maxLength` caractères, 10 000 au plus |
| Un choix dans une liste | `SettingDefinition::choice($name, $default, $choices)` | un nom parmi 1 à 64 |

La valeur par défaut est vérifiée d'après les bornes quand la définition est construite. Un espace qui n'a jamais fixé
un réglage lit sa valeur par défaut.

### L'onglet

Un module qui a une page donne un `Tab` : la route vers laquelle pointe la page de l'espace et un libellé. Il se place
avant ou après d'autres modules, 16 de chaque côté au plus ; un module nommé là que l'application n'installe pas est
ignoré, si bien qu'un module peut se placer par rapport à un module facultatif. Il n'y a aucun nombre à choisir : le
registre tire l'ordre de ces contraintes.

## Lire des définitions depuis la configuration

`ModuleDefinition::fromArray()` lit une définition et `ModuleRegistry::fromArray()` une liste de définitions, à partir
de YAML ou de JSON décodé :

```yaml
- name: forum
  label: spaces.module.forum
  kinds: [group, organization]
  requires: [members]
  permissions:
    forum.post: [member, organizer]
    forum.moderate: [organizer]
  settings:
    slow_mode: { type: boolean, default: false }
    topics_per_page: { type: integer, default: 20, min: 5, max: 100 }
    welcome: { type: text, default: '', max_length: 500 }
    layout: { type: choice, default: list, choices: [list, cards] }
  tab: { route: space_forum, label: spaces.tab.forum, before: [members], after: [courses] }
```

La lecture est stricte : une clé inconnue, une valeur du mauvais type ou hors de ses bornes est refusée avec
`InvalidModule`, et le message nomme le module et la clé.

## Le registre

`new ModuleRegistry($definitions)` vérifie les modules en bloc et les refuse avec `InvalidModuleRegistry` quand :

- un nom est déclaré deux fois, ou plus de 256 modules sont donnés ;
- un module en exige un qui n'est pas installé ;
- un module en exige un qui ne s'applique pas à chaque genre d'espace auquel il s'applique lui-même — un forum pour les
  groupes et les organisations ne peut pas exiger un module réservé aux groupes ;
- des modules s'exigent les uns les autres en cycle ; le message nomme le cycle, `a → b → a` ;
- des onglets sont placés avant et après les uns les autres en cycle.

L'**ordre par défaut des onglets** respecte chaque « avant » et chaque « après » ; là où ils laissent un choix,
l'ordre dans lequel les modules ont été donnés décide. Un espace peut quand même mettre ses propres onglets en premier
([Espaces](spaces.md#onglets)).

| Méthode | Répond à |
|---|---|
| `has($module)`, `get($module)` | Si un module est installé ; sa définition, ou `UnknownModule`. |
| `all()` | Chaque définition, par nom, dans l'ordre donné. |
| `availableFor($kind)` | Les modules qu'un genre d'espace peut activer. |
| `moduleOf($permission)` | Le module qui déclare une permission, ou `null`. |
| `dependentsOf($module)` | Les modules installés qui l'exigent. |
| `dependencyOrder()` | Chaque module après les modules qu'il exige. |
| `tabOrder()` | Les modules qui ont un onglet, dans leur ordre par défaut. |
