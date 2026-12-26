# phil/menu-builder-ui

**An editor for the menus of phil/menu-bundle: entries moved with a mouse, a finger or the keyboard, leading only to
the pages your application offers.**

phil/menu-builder-ui is a PHP library for a Symfony application on `phil/menu-bundle`. The menus you choose become
editable by the team of the site; the others stay in code.

- **Without a mouse too.** An entry moves by four buttons, by the arrow keys on its handle, or by dragging it. Each move
  is announced to screen readers, and the focus stays where it was. Without JavaScript, the same buttons work.
- **No address is typed.** An entry leads to a destination your application offers: a route, or an address you wrote
  yourself. An editor cannot publish another one.
- **Saved whole.** The menu is one row, written in one transaction. Visitors see it before a save or after it, never
  between. When two people save at once, the second is told, and nothing is overwritten.
- **Flat or nested.** The same editor makes a footer with one level and a header with up to five. The number of levels
  you set is checked by the buttons, by the pointer and by the server.
- **In several languages.** Each entry has a label for each language of the site.

## Status

Alpha: the names and the configuration may still change between two minor versions.

| Part | State |
|---|---|
| Outline of a menu and its moves | Done |
| Destinations | Done |
| Storage with Doctrine, conflicts, default menu | Done |
| Pages, Stimulus controller, English and French texts | Done |
| Tests | PHP, Node.js and Chrome; SQLite, MySQL and PostgreSQL |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, services, routes, templates and scripts. |
| [Menus](doc/menus.md) | Declaring a menu to edit, its default, its languages, what is shown. |
| [Destinations](doc/destinations.md) | The places an entry may lead to. |
| [Editing](doc/editing.md) | The page, the keyboard, who may edit, conflicts and limits. |
| [Storage](doc/storage.md) | The table, its migration and the events. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | Running the tests, and testing your destinations. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/menu-builder-ui
```

Once [installed](doc/installation.md), declare a menu and where its entries may lead:

```yaml
# config/services.yaml
services:
    app.menu.footer:
        class: Phil\MenuBuilderUi\Application\StoredMenu
        autowire: true
        autoconfigure: true
        arguments:
            $name: footer
            $title: 'Footer'
            $maxLevels: 1

    app.menu.destinations:
        class: Phil\MenuBuilderUi\Application\FixedDestinations
        autoconfigure: true
        arguments:
            $destinations:
                home: { title: 'Home', route: app_home }
                contact: { title: 'Contact', route: app_contact }
                mastodon: { title: 'Mastodon', url: 'https://social.example/@site', group: 'Elsewhere' }
```

The menu is shown as any other of `phil/menu-bundle`, and edited at the route `phil_menu_builder_ui_edit`:

```twig
{{ include('@PhilMenu/menu.html.twig', {menu: menu('footer')}) }}

<a href="{{ path('phil_menu_builder_ui_edit', {menu: 'footer'}) }}">Edit the footer</a>
```

## Requirements

PHP 8.5 or later with `ext-intl` and `ext-mbstring`, `phil/menu-bundle`, Doctrine ORM, Twig and Symfony's security.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
