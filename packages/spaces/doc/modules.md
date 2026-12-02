# Modules

A module is a feature a space may turn on: a forum, polls, a course catalogue, a file library. The bundle that provides
it declares it once, as a `ModuleDefinition`; the application gives every definition to one `ModuleRegistry`.

## A definition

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

A name — of a module, a kind of space, a setting, a role or a choice — is 1 to 64 lowercase letters, digits or `_`,
starting with a letter. A label is 1 to 200 characters of printable UTF-8. A definition holds 16 kinds, 16
dependencies, 64 permissions and 64 settings at the most; anything else is refused with `InvalidModule`.

### Permissions

A permission is the name of its module, a dot and an action: `forum.post`. A module declares only its own
permissions. Each names the roles of a space that hold it until the space chooses others, 32 at the most. The roles
are the application's: `member`, `organizer`, `teacher`, `learner` — whatever its spaces know.

### Settings

| Type | Built by | A value |
|---|---|---|
| Yes or no | `SettingDefinition::boolean($name, $default)` | `true` or `false`; `"1"`, `"0"`, `"true"`, `"false"`, `1` and `0` as a form sends them |
| A whole number | `SettingDefinition::integer($name, $default, $min, $max)` | an integer, or a string of digits, between the bounds, within ±1 000 000 000 |
| A text | `SettingDefinition::text($name, $default, $maxLength)` | UTF-8 of at most `$maxLength` characters, 10 000 at the most |
| One of a list | `SettingDefinition::choice($name, $default, $choices)` | one of 1 to 64 names |

The default is checked against the bounds when the definition is built. A space that never set a setting reads its
default.

### The tab

A module with a page gives a `Tab`: the route the page of the space links to and a label. It places itself before or
after other modules, 16 on each side at the most; a module named there that the application does not install is
ignored, so a module may place itself against an optional one. There is no number to choose: the registry draws the
order from these constraints.

## Reading definitions from configuration

`ModuleDefinition::fromArray()` reads one definition and `ModuleRegistry::fromArray()` a list of them, from decoded
YAML or JSON:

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

The reading is strict: an unknown key, a value of the wrong type or beyond its bounds is refused with `InvalidModule`,
and the message names the module and the key.

## The registry

`new ModuleRegistry($definitions)` checks the modules as a whole and refuses them with `InvalidModuleRegistry` when:

- a name is declared twice, or more than 256 modules are given;
- a module requires one that is not installed;
- a module requires one that does not apply to every kind of space it applies to itself — a forum for groups and
  organizations cannot require a module for groups only;
- modules require one another in a cycle; the message names the cycle, `a → b → a`;
- tabs are placed before and after one another in a cycle.

The **default order of the tabs** honours every before and after; where they leave a choice, the order the modules were
given decides. A space may still put its own tabs first ([Spaces](spaces.md#tabs)).

| Method | Answers |
|---|---|
| `has($module)`, `get($module)` | Whether a module is installed; its definition, or `UnknownModule`. |
| `all()` | Every definition, by name, in the order given. |
| `availableFor($kind)` | The modules a kind of space may enable. |
| `moduleOf($permission)` | The module that declares a permission, or null. |
| `dependentsOf($module)` | The installed modules that require it. |
| `dependencyOrder()` | Every module after the modules it requires. |
| `tabOrder()` | The modules with a tab, in their default order. |
