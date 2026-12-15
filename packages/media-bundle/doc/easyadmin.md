# EasyAdmin

With `easycorp/easyadmin-bundle`, the bundle registers `MediaFieldConfigurator`, and `MediaField` shows a property
that holds a medium — a `phil_media` column — in a CRUD controller:

```php
use Phil\MediaBundle\Infrastructure\EasyAdmin\MediaField;

public function configureFields(string $pageName): iterable
{
    yield TextField::new('title');
    yield MediaField::new('cover')->setCollection('covers');
}
```

| Page | What it shows |
|---|---|
| Index and detail | The medium's thumbnail — the format `admin_thumbnail` —, or its file's extension, and its name; `None` when the property is empty or the medium no longer exists |
| New and edit | `MediaPickerType`: the chosen file, a button that opens the explorer's picker in a dialog, and one that empties the field |

`setCollection()` opens the picker on a collection, unless the field's form options already name one. The picker is
the listing of the explorer grafted on the dashboard the page belongs to, whose routes need no import: load the
bundle's Stimulus controllers on the dashboard's pages — with AssetMapper, add the importmap entry of the
application's Stimulus bootstrap to the dashboard through `configureAssets()`. Pair the property with the `MediaFile`
constraint to limit what may be chosen.

## The explorer in the back office

When EasyAdminBundle is registered, the bundle grafts the file explorer on every dashboard through `#[AdminRoute]`:
`MediaAdminController` carries the attribute, and the bundle adds the tag `ea.admin_route_controller` to it only then.
The same listing, forms, access and stateless CSRF tokens answer under routes EasyAdmin names after the dashboard's —
`/admin/media` and `admin_media_index`, `admin_media_upload`, `admin_media_collection`, `admin_media_rename`,
`admin_media_move`, `admin_media_attachments` and `admin_media_delete` under a dashboard whose route is `admin` at
`/admin` — and every upload, rename, move and deletion still goes through `MediaLibrary`, so a deletion still asks the
records that show the medium first.

`MediaAdmin::menuItem()` links the dashboard's menu to it, by `MenuItem::linkTo()` on the `index` action:

```php
use Phil\MediaBundle\Infrastructure\EasyAdmin\MediaAdmin;

public function configureMenuItems(): iterable
{
    yield MenuItem::section('Content');
    yield MediaAdmin::menuItem();                                    // "Media", fa fa-photo-film
    yield MediaAdmin::menuItem('Covers', 'fa fa-image', 'covers');   // opened on a collection
}
```

The label may be a `TranslatableInterface`. On a dashboard the pages render in `@PhilMedia/easyadmin/layout.html.twig`,
which puts each page in EasyAdmin's content page — its title as the page's, its content as the main block, its own
heading in place of EasyAdmin's content header — so `phil_media.admin.layout` is not used there. Their links, their
forms and the `303` that follows a change go to the routes of the same dashboard. The dashboard's `configureAssets()`
brings the explorer's Stimulus controllers and the application's styles of its `phil-media-*` classes:

```php
public function configureAssets(): Assets
{
    return Assets::new()->addAssetMapperEntry('app');
}
```

The explorer's own routes stay as they are, without EasyAdmin: import them only where the explorer answers outside a
dashboard, and for a `MediaPickerType` shown outside one, whose picker opens on `phil_media_admin` — see
[The file explorer](admin.md).
The dashboard's firewall protects its routes, and the explorer still asks for `phil_media.admin.attribute`.

The integration is optional: without EasyAdmin, nothing of it is wired and nothing of it is loaded.
