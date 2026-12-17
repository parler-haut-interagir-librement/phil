# The settings pages

## Preferences and the site's settings

The bundle has two pages, one section at a time, each a form generated from the section's settings:

| Route | Shows | To |
|---|---|---|
| `phil_settings_preferences` | The users' settings of the section | The current user; a visitor, the settings kept for visitors |
| `phil_settings_site` | The site's settings of the section | The users of each setting's role, `site_role` by default |

In an EasyAdmin back office, the site's settings are also grafted on its dashboards
([below](#in-an-easyadmin-back-office)).

Without a section, a page redirects to its first. A section it does not show is a `404`; a page with nothing to show is
an access denied, which sends a visitor to the sign-in page. A valid form saves, then redirects to its section with
`?saved=1`, so that reloading saves nothing twice; a refused value shows the form again with its error in a `422`.
Pages are sent with `Cache-Control: no-store, private`.

## The preview

Beside its save button, the form has a preview button, named `phil_settings_preview`. A valid form submitted by it
saves nothing and sets no cookie: the page comes back, in a `200`, with the form as submitted and, for each setting of
the section, its value now and the value saving would give it, the settings that would change marked. The values read
as people choose them — a choice by its label, a boolean as yes or no, an empty text or list said as such. A refused
value shows its error as a save would, in a `422`. Saving then is pressing the save button of the same form.

Each value says where it comes from: chosen, kept in this browser for a visitor's cookie, or the default. A value
brought back to its default reads as the default once saved, so that whoever resets a setting sees which value takes
over: the declaration's, not the one being removed. An unchanged value keeps its source, a value stored earlier that
equals today's default included.

`Settings::preview()` gives the same comparison to an application's own page, as a list of `SettingPreview` whose
`currentSource` and `proposedSource` are `ValueSource` cases.

## The form

Each setting is a field named after its key, the dots as hyphens, labelled by its translation keys: a checkbox, a
number field with its bounds, a text field with its length, radio buttons or checkboxes. The fields carry no class of
their own, so the classless stylesheet of `phil/ux-css` dresses them. A refused value is an error on its field, written
in the reader's language from the `phil_settings` domain, in English and French.

The form is named `phil_settings`, which is the identifier of its CSRF token. The bundle adds it to the stateless
tokens of FrameworkBundle: the protection checks the origin of the request and needs no session, so a visitor can save
their display preferences without one. The container refuses to build when forms are used without their CSRF
protection.

## The template

Outside an EasyAdmin dashboard, the pages render `template`. `@PhilSettings/settings.html.twig`, the default, is a page
of its own; an application gives its own, extending its layout and including the part the bundle renders:

```twig
{# templates/settings.html.twig #}
{% extends 'base.html.twig' %}

{% block title %}{{ ('phil_settings.title.' ~ scope)|trans({}, 'phil_settings') }}{% endblock %}

{% block body %}
    {{ include('@PhilSettings/_settings.html.twig') }}
{% endblock %}
```

| Variable | Holds |
|---|---|
| `form` | The form's view |
| `sections` | Each section shown: `key`, `label`, `translation_domain`, `url`, `current` |
| `section` | The current `SectionDefinition` |
| `scope` | `user` or `site` |
| `saved` | Whether the last change was saved |
| `preview` | The settings of the section before a save, empty unless previewed: `key`, `label`, `translation_domain`, `current`, `proposed`, `changed`, `current_source` and `proposed_source`, a value being parts, each a `message` with its translation `domain`, or a text when the domain is null, and a source `stored`, `cookie` or `default`, translated by `phil_settings.source.<source>` |

The part renders the sections as a `nav` whose current link has `aria-current="page"`, the section's title and help,
the status once saved, the preview as a table, and the form with its two buttons.

## In an EasyAdmin back office

With EasyAdminBundle (5.11.2 or later) registered, the bundle grafts the page of the site's settings on every dashboard
through `#[AdminRoute]`, with the same sections, roles, refusals, form and preview. EasyAdmin names its route after
the dashboard's:

| Route under the dashboard `admin` | Path under the dashboard's | Same page as |
|---|---|---|
| `admin_settings_site` | `/settings/{section}` | `phil_settings_site` |

On this route the page renders in `@PhilSettings/easyadmin/layout.html.twig`, inside the dashboard's menu and theme,
instead of `template`: the title of the page becomes EasyAdmin's page title, and the part the bundle renders, under its
own heading, EasyAdmin's `main` block; EasyAdmin's content header is left out. The links between sections and the
redirections — to the first section, after a save — stay on the route of the same dashboard. Importing
`config/routes/site.php` is then optional: without EasyAdmin, or for a page outside the back office, the bundle's route
works as before. The preferences are not grafted: they are the users' own, and keep their route and `template`.

The dashboard's menu links to the page:

```php
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use Phil\SettingsBundle\Infrastructure\EasyAdmin\SettingsAdmin;

public function configureMenuItems(): iterable
{
    yield MenuItem::section('Site');
    yield SettingsAdmin::menuItem();
}
```

`SettingsAdmin::menuItem()` is `MenuItem::linkTo(SettingsController::class)` on the `site` action, labelled
`phil_settings.title.site` of the `phil_settings` domain, with the icon `fa fa-sliders`; its arguments change both.
`SettingsAdmin::menuItems()` gives the same link in a list. Cover the dashboard's path with the firewall, as for any page
of the back office; every setting is still shown only to the users of its role.
