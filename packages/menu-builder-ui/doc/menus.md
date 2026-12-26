# Menus

## Declaring a menu to edit

Each menu is a `StoredMenu` service. Autoconfiguration tags it for `phil/menu-bundle` and for the editor:

```yaml
# config/services.yaml
services:
    app.menu.main:
        class: Phil\MenuBuilderUi\Application\StoredMenu
        autowire: true
        autoconfigure: true
        arguments:
            $name: main
            $title: 'Main menu'
            $maxLevels: 2
            $default: '@App\Menu\DefaultMainMenu'
```

| Argument | Role |
|---|---|
| `$name` | The name given to `menu()` in the templates: up to 100 letters, digits, `_`, `-` and `.` |
| `$title` | What the editor calls it |
| `$maxLevels` | 1 for a flat menu, up to 5. By default, 2 |
| `$default` | A `MenuBuilder` or a `Menu`, shown while nothing is saved |

Without autoconfiguration, tag the service `phil_menu.builder` and `phil_menu_builder_ui.menu`.

## The default menu

A site that already has its menu in code keeps it as the default:

```php
namespace App\Menu;

use Phil\MenuBundle\Application\MenuBuilder;
use Phil\MenuBundle\Application\MenuContext;
use Phil\MenuBundle\Domain\Menu;
use Phil\MenuBundle\Domain\MenuItem;

final readonly class DefaultMainMenu implements MenuBuilder
{
    // Another name than the edited menu: phil/menu-bundle refuses two builders of the same one.
    public function name(): string
    {
        return 'main_default';
    }

    public function build(MenuContext $context): Menu
    {
        return Menu::of($this->name(), [
            MenuItem::of('home', 'menu.home')->withRoute('app_home'),
            MenuItem::of('games', 'menu.games')->withRoute('app_games'),
        ], 'messages');
    }
}
```

The first time the menu is edited, its entries come from the default: their order, their levels, and their labels
translated in each language. An entry keeps its link when one of the first 500 [destinations](destinations.md) leads to
the same route with the same parameters, or to the same address. Otherwise it loses it, and the page says so. Levels
beyond the maximum are brought back to it. A default of more than 200 entries is not taken up.

Icons, descriptions, counts and attributes are not edited. Add them with a `MenuDecorator` of `phil/menu-bundle`, which
runs on edited menus too.

## What is shown

- The label in the visitor's language; then the one of the same language elsewhere, `fr` for `fr_CA`; then the first of
  the configured languages that has one.
- An entry whose destination no longer exists loses its link. It stays as a title while it holds other entries.
- An entry that leads nowhere and holds nothing is not shown.
- When the row cannot be read, or a provider of destinations fails, the default is shown and an error is logged. The
  site stays up.

Reducing `$maxLevels` does not change a saved menu: the public sees its levels until someone opens it and saves it.
Likewise, labels in a language removed from the configuration go away at the next save.

Showing a menu runs one query, then asks the providers once for its destinations. `phil/menu-bundle` builds a menu once
per page.
