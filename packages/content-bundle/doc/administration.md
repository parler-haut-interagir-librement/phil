# Administration and working copies

The administration edits and publishes the contents from a back office. Its pages go through the bundle's application
services — `ContentManager`, `WorkingCopies`, `PublicationSchedule` —, so they validate, refuse, dispatch the page
events and write exactly as the console and PHP do. An EasyAdmin dashboard links to them.

## Enabling it

```yaml
# config/packages/phil_content.yaml
phil_content:
    admin:
        enabled: true
        role: ROLE_EDITOR
        layout: admin/content_layout.html.twig   # a template of the back office, with "title" and "content" blocks
        timezone: America/Toronto

# config/routes/phil_content_admin.yaml
phil_content_admin:
    resource: '@PhilContentBundle/config/routes_admin.php'
    prefix: /admin/contents
```

The routes go behind the application's firewall; every page asks `admin.role` again, then the right of what it shows
or does ([rights](#rights)). The administration needs
SecurityBundle with the CSRF protection (`framework.csrf_protection`), and `symfony/translation` for its labels, in the
`phil_content` domain, in English and in French.

In the EasyAdmin dashboard:

```php
use Phil\ContentBundle\Infrastructure\EasyAdmin\ContentAdmin;

public function configureMenuItems(): iterable
{
    yield MenuItem::linkToDashboard('Dashboard', 'fa fa-home');
    yield from ContentAdmin::menuItems();
}
```

`ContentAdmin::menuItems()` needs `easycorp/easyadmin-bundle`; the pages themselves do not.

## The pages

| Route | Path under the prefix | Does |
|---|---|---|
| `phil_content_admin_list` | `/` | Each kind of `phil_content.roots`, its contents and, per locale, the place of the draft, its version and the version readers are served |
| `phil_content_admin_create` | `/new/{resourceKey}` | Creates a content of the kind in a locale, with its slug, then opens its editing page |
| `phil_content_admin_edit` | `/{reference}/{locale}` | The editing page of one content in one locale |
| `phil_content_admin_autosave` | `/{reference}/{locale}/autosave` | Keeps the editing form as the author's autosave; answers 204, or 422 with the reason |
| `phil_content_admin_history` | `/{reference}/{locale}/history` | The publications of the locale, the latest first; with `?from=1&to=2`, the normalized fields that differ between those two versions (`ContentArchive::compare()`) |

The editing page shows the fields the draft's capabilities give — template, slug, title, summary, SEO title,
description and canonical URL, the text's format and the text, and the three SEO flags — and its buttons:

| Button | Does |
|---|---|
| Save the draft | `ContentManager::edit()`; the author's autosave is discarded |
| Publish | `ContentManager::editAndPublish()`: saves and publishes, or does neither. A body the conversion into UJO does not keep whole is refused: the page lists what would be lost, and publishes once « publish anyway » is ticked |
| Take offline | `ContentManager::unpublish()` |
| Discard the changes | `ContentManager::removeDraft()` |
| Schedule, cancel what is scheduled | `PublicationSchedule::schedule()` and `cancel()`, at a moment of `admin.timezone`; shown only when a schedule is installed. A publication is approved with the draft shown: changed since, it is not scheduled |
| Save as a named draft, use it, delete | `WorkingCopies::saveNamed()`, `applyNamed()`, `deleteNamed()` |
| Restore them, discard them | `WorkingCopies::applyAutosave()` and `discardAutosave()` on the author's autosave |
| Delete for good | `ContentManager::delete()`: every locale, version, working copy and address of the content; then the list |

- **A refusal shows its reason** and keeps what was typed, answered 422: a slug taken, a value refused, a publication
  that loses content.
- **Only the fields that were changed are written**, when the page is saved or published and when a working copy is used: a
  value the locales share is not copied onto the locale, which keeps following it, and a flag nobody set stays unset.
- **Two people on one draft**: each form carries the `revision` of the draft it shows. When someone else changed the
  draft since, to save, publish, discard the changes, use a named draft or restore an autosave is refused, answered 422,
  and nothing is written. The page keeps what was typed, lists each field whose draft says something else, and takes the
  new revision: saving again is then a choice. A template of the application that replaces
  `@PhilContent/admin/edit.html.twig` keeps the hidden field `revision`; a form without it is refused the same way.
- **What is scheduled** is listed for whoever may save or publish the content. A draft changed after its publication was
  scheduled is not put online: the list says so, and someone who may publish schedules it again
  ([publication.md](publication.md#scheduled-publication)).
- **A moment in the hour that repeats**, when the clocks go back, is its first passage, in every time zone; one in the hour
  the clocks skip is refused.
- **Every form carries a CSRF token** of the id `phil_content_admin`; a form without it is answered 400.
- **Every page is answered `no-store`.**
- **The author** is the user identifier of the security token; a request without a signed-in user is refused.

## Rights

Each kind of `phil_content.roots` gives seven rights, each to a role of `phil_content.permissions`
([configuration.md](configuration.md#permissions)); a right a kind leaves out asks `admin.role`, so that an application
that configures none keeps one role for everything. `ContentVoter` decides them as the attributes of
`Infrastructure\Security\ContentPermission`, asked on a `ContentReference`, or on a resource key for the kind alone:

| Right | Attribute | The administration asks it to |
|---|---|---|
| `view` | `phil_content.view` | list the kind and each of its contents, open the editing page |
| `create` | `phil_content.create` | open the creation page and create (on the kind) |
| `save` | `phil_content.save` | save, discard the changes, keep and apply named drafts, autosave and restore |
| `delete` | `phil_content.delete` | delete for good |
| `publish` | `phil_content.publish` | publish (with `save`), take offline, schedule and cancel |
| `history` | `phil_content.history` | read the history and compare two versions (with `view`) |
| `others` | `phil_content.others` | do any of the above on a content that is not the user's own |

```yaml
phil_content:
    admin:
        enabled: true
        role: ROLE_EDITOR
    permissions:
        static_page:
            create: ROLE_CHIEF
            publish: ROLE_CHIEF
            delete: ROLE_CHIEF
            history: ROLE_CHIEF
            others: ROLE_CHIEF
```

- **A content is the user's own** when `Application\Contract\ContentOwners` names their user identifier
  ([extension-points.md](extension-points.md#contentowners)). Without an implementation, or for a content it answers
  `null` for, every content is someone else's, and `others` is asked on each.
- **A right refused is answered 403**, and the page shows no button nor link for it: an editor without `publish` sees
  no « Publish », without `history` no « History ».
- **The history is the editors' for every kind.** A version that was replaced keeps what the content said then, which
  its readers may no longer be meant to read: the page asks `history`. The public archive of `phil_content.archives`
  ([publication.md](publication.md)) stays readable by everyone, as its kinds declare.
- **Outside the administration**, a controller of the application asks the same rights:

```php
use Phil\ContentBundle\Infrastructure\Security\ContentPermission;

$this->denyAccessUnlessGranted(ContentPermission::Publish->value, $reference);
```

A kind that is not a root is not decided by `ContentVoter`, so it is refused unless another voter allows it. The
console commands run without a user and ask no right.

## Working copies

A working copy is submitted data kept beside the draft of a locale, written into it only when an editor applies it. It
is stored in the table `phil_content_working_copy` ([storage.md](storage.md#working-copies)).

| Kind | Belongs to | Kept |
|---|---|---|
| Autosave | one author, read by nobody else | as the author types, replacing their previous one; removed once applied, or when the author saves or publishes the draft |
| Named draft | the content, read by every editor | under a name of 1 to 100 characters, replaced when saved again under the same name; stays once applied |

`Application\Editing\WorkingCopies`:

| Method | Does |
|---|---|
| `autosave(ContentReference, $locale, string $author, array $data): WorkingCopy` | keeps the author's autosave |
| `autosaved(ContentReference, $locale, string $author): ?WorkingCopy` | the author's autosave |
| `discardAutosave(ContentReference, $locale, string $author)` | removes it, if any |
| `applyAutosave(ContentReference, $locale, string $author, ?string $revision = null)` | writes it into the draft through `ContentManager::edit()`, then removes it |
| `saveNamed(ContentReference, $locale, string $name, string $author, array $data): WorkingCopy` | keeps a named draft |
| `named(ContentReference, $locale): list<WorkingCopy>` | the named drafts, by name |
| `applyNamed(ContentReference, $locale, string $name, ?string $revision = null)` | writes a named draft into the draft |
| `deleteNamed(ContentReference, $locale, string $name)` | removes it |

- The data is the submitted data of the pipeline ([pipeline.md](pipeline.md#submitted-data)), 256 KiB of JSON at most;
  it is validated when applied, as any edit. With a `$revision`, it is applied to that draft only
  ([content-manager.md](content-manager.md#two-editors-of-one-draft)).
- A content that does not exist, or a locale not served, is refused before anything is kept. A missing autosave or named
  draft is a `ContentNotFound`.
- `ContentManager::delete()` removes the working copies of the content with it, and so does the erasure of one of its
  versions ([publication.md](publication.md#erasing-one-version)).

## The data of an author

A working copy names its author, by the user identifier of the security token. With `phil/privacy-bundle` in the kernel,
`Infrastructure\Privacy\ContentPrivacy` answers for the module `content` in its access and erasure requests:

| Working copy | Export | Erasure |
|---|---|---|
| Autosave | content, locale, date and data | deleted: nobody else reads it |
| Named draft they saved last | the same, and its name | stays with the content for its other editors, without their name |

- **The subject of the request is that same user identifier.** An application whose requests name people otherwise — an
  account number, when people sign in by email address — writes its own exporter and eraser over
  `Application\Editing\AuthorPrivacy`: `export(string $author)` and `forget(string $author)`.
- An identifier that changed leaves the older copies under the older identifier: ask for both.
- What the text of a content says of a person is not found by their identifier: erase the version that says it
  ([publication.md](publication.md#erasing-one-version)).

## The autosave controller

The editing form carries the Stimulus controller `phil--content-bundle--autosave`, served from `assets/` by the
Symfony UX conventions (AssetMapper or Webpack Encore). Once the typing stops for `delay` milliseconds — 2000 by
default —, it posts the form, its fields and its CSRF token, to the autosave route; one save runs at a time, and a change
made meanwhile is saved after it. The form's `data-autosave-state` attribute says `saving`, `saved` or `failed`, for a
style or a live region. Nothing is kept in the browser.
