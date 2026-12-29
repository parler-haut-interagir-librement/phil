# The file explorer

## Routes

In an EasyAdmin back office, the explorer answers on the routes of each dashboard without importing these: see
[EasyAdmin](easyadmin.md#the-explorer-in-the-back-office). Import them for the explorer outside a dashboard, and for the
picker of a `MediaPickerType` shown outside one.

```yaml
# config/routes/phil_media_admin.yaml
phil_media_admin:
    resource: '@PhilMediaBundle/config/admin_routes.php'
    prefix: /admin/media
```

The application puts the prefix behind its firewall. The explorer asks the application's security for `attribute`,
`ROLE_ADMIN` by default, before every listing, the picker included, and every change: on the collection listed or
uploaded into, on the medium renamed, moved or deleted and on the collection it is moved to (`null`, the root, when none), on nothing for a new collection. A role, or the attribute of
a voter that decides by the subject, opens it; anything else answers `403`, and so does every request when Symfony's
security is not installed. The menu of collections and the destinations of a move name only the collections open to
the user, and the media outside every collection only when the root is.

```yaml
phil_media:
    admin:
        attribute: MEDIA_MANAGE   # a voter's attribute; ROLE_ADMIN by default
```

| Route | Method and path | |
|---|---|---|
| `phil_media_admin` | `GET /` | The listing: `collection`, `view` (`grid` or `list`), `page`; `picker=1` for the picker |
| `phil_media_admin_upload` | `POST /upload` | `files[]`, several at once, into `collection` |
| `phil_media_admin_collection` | `POST /collections` | A collection: `key` and `name` |
| `phil_media_admin_rename` | `POST /{id}/rename` | `filename` |
| `phil_media_admin_move` | `POST /{id}/move` | `collection`, or `''` for none |
| `phil_media_admin_attachments` | `GET /{id}/attachments` | The files a PDF document carries, as a page or as JSON |
| `phil_media_admin_delete` | `POST /{id}/delete` | The medium, as `MediaLibrary::delete()` |

## The listing

`MediaAdminController` lists the media of a collection, or of none, newest first, `page_size` at a time, as a grid of
thumbnails or a list; each medium has its name, its media type, its size in pixels and in kibibytes, and its forms to
rename, move and delete it. An image's thumbnail is the format `admin_thumbnail`, 240 × 240 fitted, which the bundle
declares unless the application declares a format of that name; another file shows its extension.

Every form works without JavaScript: it posts, and the browser is sent back with a `303` to the listing, which says
what was done or what was refused — a file too large, a name refused, a collection that exists, a medium in use.
Asked for JSON, the same routes answer JSON, `422` on a refusal. The answer carries `Vary: Accept`, so that a cache keeps
the two forms apart.

A form posted from another site is refused with a `403`. `ExplorerAccess` asks for two things:

- the browser's `Sec-Fetch-Site` says `same-origin`, or, when it sends none, its `Origin` is this site's;
- the form passes Symfony's stateless CSRF check of the token `phil_media_explorer`. Each form carries the field
  `_csrf_token`, rendered with the name of the token's cookie (`csrf-token` by default, FrameworkBundle's
  `csrf_protection.cookie_name`). As a form is sent, the `explorer` and `upload` controllers replace it by a new
  random token and set it in a cookie of that name (`__Host-` first and `secure` over HTTPS, same-site only), so that
  the field and the cookie carry the same token; without JavaScript the field keeps the name and the origin alone
  decides. `SameOriginCsrfTokenManager` refuses a token that is neither, and a cookie of another token when the
  browser's headers do not name this site; FrameworkBundle clears the cookie on the answer.

The bundle adds the token to FrameworkBundle's `csrf_protection.stateless_token_ids`, which turns
`framework.csrf_protection` on: leave it on.
With `csrf_protection: false`, the container stops with a `LogicException` that says so.

```yaml
phil_media:
    admin:
        layout: '@PhilMedia/admin/layout.html.twig'   # outside a dashboard: "title", "stylesheets", "javascripts", "content"
        page_size: 48
        max_upload_bytes: 33554432                      # 32 MiB; PHP's upload_max_filesize must allow it
        attribute: ROLE_ADMIN                           # the role or voter attribute that opens the explorer
```

The layout is the application's, on the explorer's own routes: its stylesheets and the Stimulus application go there.
On the routes of an EasyAdmin dashboard, the pages render in the dashboard's layout instead, and `layout` is not used:
see [EasyAdmin](easyadmin.md#the-explorer-in-the-back-office). The bundle's templates are plain HTML with `phil-media-*`
classes, and the application may override any of them under `templates/bundles/PhilMediaBundle/`; they link to the
pages through the `routes` variable, the routes of the request's dashboard or the bundle's.

## The attachments of a PDF

A PDF document can carry files inside it — a spreadsheet of names behind a poster, a draft left attached —, which
leave with every copy of it. Each PDF of the listing links to `phil_media_admin_attachments`, which lists them before
the document is published: their names, descriptions and declared sizes, and the names more than one bears, each
duplicate marked. Asked for JSON, it answers `{"complete": bool, "files": [{"name", "description", "size",
"duplicate"}]}`, and carries `Vary: Accept` in both forms. A medium that is not a PDF is a `404`; the attribute is asked
on the medium.

`MediaLibrary::pdfAttachments()` gives the same list, `PdfAttachments`, or `null` for another file. It reads every file
specification that embeds a file (`/EF`) — the `EmbeddedFiles` tree, `FileAttachment` annotations, a portfolio — in the
file as it is and in its compressed object streams, so that a file an incremental update removed, still in the bytes,
is listed too. The list is not `complete` when the document is encrypted, its names then unreadable, when an object
stream is not compressed with `FlateDecode` alone or does not inflate, or past its limits (16 MiB of object streams,
1,000 files): such a document cannot be said to carry nothing, and the page says so.

## Stimulus

With AssetMapper, the bundle maps its controllers under `@phil/media-bundle`; StimulusBundle registers them from
`assets/package.json`:

| Controller | Identifier | What it does |
|---|---|---|
| `explorer` | `phil--media-bundle--explorer` | Switches between grid and list without reloading, remembers the choice in the browser, asks before a deletion, gives each form a new CSRF token as it is sent |
| `upload` | `phil--media-bundle--upload` | Sends each chosen or dropped file in its own request with a new CSRF token, with a progress bar, refuses a file too large before sending it, then reloads the listing |
| `picker` | `phil--media-bundle--picker` | Opens the picker in a `<dialog>`, follows its collections and pages inside it, and fills the field with the chosen medium |
| `placeholder` | `phil--media-bundle--placeholder` | Paints a medium's tiny preview behind its image while it loads, for the `Img` and `Picture` components — see [Responsive images](images.md#placeholders) |

## The picker

```php
use Phil\MediaBundle\Infrastructure\Form\MediaPickerType;

$builder->add('cover', MediaPickerType::class, ['collection' => 'covers']);
```

With `symfony/form`, `MediaPickerType` is a hidden field holding the medium's identifier, its data a `MediaId`, shown
with the chosen file's name and thumbnail, a button that opens the picker — the listing without the layout, each
medium a button —, and one that empties the field. The picker is the explorer of the request's dashboard on a page
of an EasyAdmin back office, `phil_media_admin` anywhere else. `collection` opens the picker on a collection; a value that is no
identifier is a transformation failure, `This is not a medium.`. The bundle adds its form theme,
`@PhilMedia/form/media_picker.html.twig`, to Twig's. Pair the field with the `MediaFile` constraint to limit what may
be chosen: the picker shows every collection open to the user.

When the explorer answers an error, redirects — to a sign-in page, once the session has ended — or cannot be reached,
the dialog says that the files could not be listed, and shows nothing of the answer.

The field asks the explorer's access too, the configured attribute on the medium: an identifier of a medium the user
may not use in the explorer, written into the hidden input by hand, is the same transformation failure, and the name
and thumbnail of such a medium are never shown. The medium the record already held is kept, and shown, even when it
lies in a collection closed to the user. Without Symfony's security, the explorer answers nobody, and the field takes
only the medium it held.
