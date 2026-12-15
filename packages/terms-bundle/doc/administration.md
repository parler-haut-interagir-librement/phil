# Administration

With `admin.enabled`, the routes of `config/routes/admin.php` — or, in an EasyAdmin back office, those of the
dashboard ([below](#in-an-easyadmin-back-office)):

| Route | Page |
|---|---|
| `phil_terms_admin_list` | The policies, whether each is required and renewed, and their versions with their moments, material flag and locales |
| `phil_terms_admin_publish` | The form that publishes the next version of a policy |

The form asks for the text in each of `locales` — a locale left empty is left out —, the format, the moment it takes
effect in `timezone` — empty or past, it takes effect when published — and whether it is material, unticked by default.
A published version is never changed: a correction is the next version.

The moments are kept in UTC; the list shows them in `timezone`, which its tables name in their caption.

It needs Twig, `security.authorization_checker` and `security.csrf.token_manager`; the translator gives its words in
the user's language.

## The recipes of the kit

The pages draw their parts with the recipes of the kit, from the PHIL UX kit or the Shadcn kit
([Installation](installation.md#install-the-recipes-of-the-kit)): an `Alert` for a version published or a refusal, a
`Badge` for whether a policy is required, a `Button` that leads to the form, a `Table` of the versions, and, on the
form, a `Field` with its `Field:Label` around each control — `NativeSelect` for the format, `Textarea` for each text,
`Input` for the moment and the licence, `Checkbox` for the material flag — and its `Field:Description`. Only the props
both kits share are passed, and no template writes a word of its own.

## Role and token

Every page checks `admin.role`; a user without it meets the firewall, as on any denied page. The form carries a CSRF
token of id `phil_terms`; a form without a valid one is refused with a `400`. A refusal — no text, a document that is
not UJO, a moment that does not read, a number taken meanwhile — is shown on the form with a `422`, the draft kept.

## Layout

Outside an EasyAdmin back office, the pages extend `admin.layout`, a template that defines the `title` and `content`
blocks. The default is a bare HTML page that asks robots not to index it; an application with a back office of its own
points it to a template of that back office. On an EasyAdmin dashboard, `admin.layout` is not used: see below.

Every page also receives `routes`, the route name of each page by `list` and `publish`: the bundle's, or the
dashboard's. A page the application overrides in `templates/bundles/PhilTermsBundle/` links through it, so that its
links stay on the dashboard in a back office.

## In an EasyAdmin back office

With EasyAdminBundle (5.11.2 or later) registered, the bundle grafts the same pages on every dashboard through
`#[AdminRoute]`, with the same role, token, refusals and forms. EasyAdmin names their routes after the dashboard's:

| Route under the dashboard `admin` | Path under the dashboard's | Same page as |
|---|---|---|
| `admin_terms_list` | `/terms` | `phil_terms_admin_list` |
| `admin_terms_publish` | `/terms/{policy}/publish` | `phil_terms_admin_publish` |

On these routes the pages render in `@PhilTerms/easyadmin/layout.html.twig`, inside the dashboard's menu and theme:
the page's `title` becomes the page title and its `content` EasyAdmin's `main` block; the page keeps its own heading,
so EasyAdmin's content header is left out. Their links and the redirection after a publication stay on the routes of
the same dashboard. Importing `config/routes/admin.php` is then optional: without EasyAdmin, or for pages outside the
back office, the bundle's routes work as before.

The dashboard's menu links to the list:

```php
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use Phil\TermsBundle\Infrastructure\EasyAdmin\TermsAdmin;

public function configureMenuItems(): iterable
{
    yield MenuItem::section('Legal');
    yield TermsAdmin::menuItem();
}
```

`TermsAdmin::menuItem()` is `MenuItem::linkTo(TermsAdminController::class)` on the `list` action, labelled
`menu.terms` of the `phil_terms` domain, with the icon `fa fa-file-contract`; its arguments change both.
`TermsAdmin::menuItems()` gives the same link in a list. Cover the dashboard's path with the firewall, as for any page
of the back office; every page still checks `admin.role`.
